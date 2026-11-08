<?php

namespace App\Wiki;

use App\Worker\BackgroundWorker;
use FrankenPHP\WorkerHandle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\Chunk\ServerSentEvent;
use Symfony\Component\HttpClient\EventSourceHttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The background worker following Wikimedia's live stream of recent changes:
 * it aggregates them, and four times a second publishes the aggregates as the
 * "wiki" vars, which requests read from memory, and to the Mercure hub, which
 * pushes them to the browsers.
 */
#[AsTaggedItem('firehose')]
final class Firehose implements BackgroundWorker
{
    public const VARS = 'wiki';
    public const TOPIC = 'wiki';

    private const PUBLISH_EVERY = 0.25;

    /** Seconds without a change before the stream counts as down */
    private const SILENCE = 10;

    /** How long the last setVars() took, in microseconds */
    private float $publishedIn = 0;

    /**
     * @param string $source "live", "replay" of the recording, or "auto": live, and the recording when the network is down
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%app.firehose_url%')]
        private readonly string $url,
        #[Autowire('%env(FIREHOSE_SOURCE)%')]
        private readonly string $source,
        private readonly FirehoseRecording $recording,
    ) {
    }

    public function run(WorkerHandle $handle): void
    {
        $stats = new EditStats(microtime(true));

        // feeds $stats with each change, and hands over four times a second
        foreach ($this->follow($stats) as $_) {
            $this->publish($handle, $stats);

            // false once FrankenPHP drains the worker: a restart, a deploy, the shutdown
            if (!$handle->tick()) {
                return;
            }
        }
    }

    /**
     * @return \Generator<int, null>
     */
    private function follow(EditStats $stats): \Generator
    {
        $due = 0.0;
        foreach ($this->changes($stats) as $change) {
            if (null !== $change) {
                $stats->add($change, microtime(true));
            }
            if (microtime(true) >= $due) {
                yield;
                $due = microtime(true) + self::PUBLISH_EVERY;
            }
        }
    }

    /**
     * Each change as it comes, null after a quarter of a second without one.
     *
     * @return \Generator<int, array<string, mixed>|null>
     */
    private function changes(EditStats $stats): \Generator
    {
        if ('replay' !== $this->source) {
            yield from $this->live($stats);
        }

        yield from $this->replay($stats);
    }

    /**
     * The changes of the stream. EventSourceHttpClient reconnects when it
     * drops; past a silence, "auto" hands over to the recording.
     *
     * @return \Generator<int, array<string, mixed>|null>
     */
    private function live(EditStats $stats): \Generator
    {
        $client = new EventSourceHttpClient($this->httpClient, reconnectionTime: 2);
        $lastChange = microtime(true);

        while (true) {
            try {
                $source = $client->connect($this->url);
                // stream() returns after a timeout chunk, the loop calls it again
                while (null !== $source) {
                    foreach ($client->stream($source, self::PUBLISH_EVERY) as $chunk) {
                        if ($chunk->isTimeout()) {
                            if (microtime(true) - $lastChange > self::SILENCE) {
                                $stats->disconnected(\sprintf('no change for %d seconds', self::SILENCE));
                                if ('auto' === $this->source && $this->recording->exists()) {
                                    $source->cancel();

                                    return;
                                }
                            }

                            yield null;
                        } elseif ($chunk->isLast()) {
                            $source = null;
                        } elseif ($chunk instanceof ServerSentEvent && \is_array($change = json_decode($chunk->getData(), true))) {
                            $lastChange = microtime(true);
                            $stats->connected('live');

                            yield $change;
                        }
                    }
                }
                $stats->disconnected('the stream ended');
            } catch (ExceptionInterface $e) {
                $stats->disconnected($e->getMessage());
            }

            // a second before connecting again, the worker ticks meanwhile
            for ($i = 0; $i < 4; ++$i) {
                usleep(250_000);

                yield null;
            }
        }
    }

    /**
     * The changes of the recording, in a loop, at the pace they were recorded.
     *
     * @return \Generator<int, array<string, mixed>|null>
     */
    private function replay(EditStats $stats): \Generator
    {
        if (!$this->recording->exists()) {
            throw new \LogicException(\sprintf('No recording to replay in "%s", run "bin/console app:firehose:record".', $this->recording->path()));
        }

        while (true) {
            $stats->connected('replay');
            $start = microtime(true);
            foreach ($this->recording->events() as ['at' => $at, 'data' => $data]) {
                while (0 < $wait = $at - (microtime(true) - $start)) {
                    usleep((int) (1e6 * min($wait, self::PUBLISH_EVERY)));

                    yield null;
                }
                if (\is_array($change = json_decode($data, true))) {
                    yield $change;
                }
            }
        }
    }

    private function publish(WorkerHandle $handle, EditStats $stats): void
    {
        $snapshot = $stats->snapshot(microtime(true));
        $snapshot['publishedIn'] = round($this->publishedIn, 1);

        $start = hrtime(true);
        $handle->setVars(self::VARS, $snapshot);
        $this->publishedIn = (hrtime(true) - $start) / 1000;

        try {
            mercure_publish(self::TOPIC, json_encode($snapshot, \JSON_THROW_ON_ERROR));
        } catch (\RuntimeException) {
            // no hub: the pages keep polling /stats.json instead
        }
    }
}
