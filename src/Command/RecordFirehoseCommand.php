<?php

namespace App\Command;

use App\Wiki\FirehoseRecording;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\Chunk\ServerSentEvent;
use Symfony\Component\HttpClient\EventSourceHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand('app:firehose:record', 'Records the stream of Wikimedia, for the firehose worker to replay when the network is down')]
final class RecordFirehoseCommand
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly FirehoseRecording $recording,
        private readonly Filesystem $filesystem,
        #[Autowire('%app.firehose_url%')]
        private readonly string $url,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('How long to record, in seconds')] int $seconds = 300): int
    {
        $client = new EventSourceHttpClient($this->httpClient);
        $temporary = $this->recording->path().'.part';
        $this->filesystem->dumpFile($temporary, '');
        $file = new \SplFileObject($temporary, 'w');
        $start = microtime(true);
        $count = 0;

        $io->progressStart($seconds);
        $source = $client->connect($this->url);
        while (($elapsed = microtime(true) - $start) < $seconds) {
            foreach ($client->stream($source, 1) as $chunk) {
                $io->progressAdvance((int) (microtime(true) - $start) - (int) $elapsed);
                $elapsed = microtime(true) - $start;
                if ($elapsed >= $seconds) {
                    break 2;
                }
                if ($chunk->isTimeout()) {
                    continue;
                }
                if ($chunk->isLast()) {
                    // the stream ended: reconnect
                    $source = $client->connect($this->url);
                    continue 2;
                }
                if ($chunk instanceof ServerSentEvent && '' !== $chunk->getData()) {
                    $file->fwrite(FirehoseRecording::line($elapsed, $chunk->getData()));
                    ++$count;
                }
            }
        }
        $source->cancel();
        $io->progressFinish();

        $file = null;
        $this->filesystem->rename($temporary, $this->recording->path(), true);
        $io->success(\sprintf('%d events recorded in %s', $count, $this->recording->path()));

        return Command::SUCCESS;
    }
}
