<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Phones that aren't there: they say hello, answer the poll, pick a team and
 * tap during the races, like the room would. To rehearse the talk, to load the
 * server, and as the fallback when the network of the room fails.
 */
#[AsCommand('app:audience:simulate', 'Simulates phones playing the race')]
final class SimulateAudienceCommand
{
    public function __invoke(
        SymfonyStyle $io,
        #[Option('The URL of the app')] string $url = 'http://localhost:8080',
        #[Option('How many phones')] int $phones = 200,
        #[Option('Taps per second of each phone during a race')] float $taps = 6.0,
        #[Option('Seconds to run, 0 for until interrupted')] int $seconds = 0,
    ): int {
        $client = HttpClient::create(['headers' => ['Content-Type' => 'application/json']], max(6, $phones));
        $teams = \count($client->request('GET', $url.'/room.json')->toArray()['teams']);
        $fleet = [];
        for ($i = 0; $i < $phones; ++$i) {
            $fleet[] = ['phone' => 'sim-'.bin2hex(random_bytes(6)), 'team' => $i % $teams, 'carry' => 0.0, 'hello' => $i % 20, 'voted' => false];
        }

        $io->writeln(\sprintf('%d phones on %s, %.1f taps/s each during races. Ctrl+C to stop.', $phones, $url, $taps));

        $until = $seconds ? microtime(true) + $seconds : \INF;
        $pending = [];
        $room = null;
        $stats = ['sent' => 0, 'ok' => 0, 'failed' => 0, 'time' => 0.0];
        $round = 0;

        for ($next = microtime(true); microtime(true) < $until; ++$round) {
            // the phase of the room, once a second
            if (0 === $round % 4) {
                try {
                    $room = $client->request('GET', $url.'/room.json')->toArray();
                    $offset = $room['now'] - microtime(true);
                } catch (ExceptionInterface) {
                    $room = null;
                }
            }
            $now = microtime(true) + ($offset ?? 0);
            $racing = $room && 'race' === $room['phase'] && $now >= $room['startsAt'] && $now < $room['endsAt'];

            foreach ($fleet as &$phone) {
                // answers the poll once, a few seconds after it opens
                $polling = $room && 'poll' === $room['phase'];
                if ($polling && !$phone['voted'] && lcg_value() < 0.05) {
                    $choices = array_keys(array_filter([0.45, 0.7, 0.4, 0.5, 0.1], static fn (float $odds): bool => lcg_value() < $odds));
                    $pending[] = $client->request('POST', $url.'/play/vote', ['json' => ['phone' => $phone['phone'], 'choices' => $choices]]);
                    ++$stats['sent'];
                }
                $phone['voted'] = $polling && ($phone['voted'] || isset($choices));
                unset($choices);

                $count = 0;
                if ($racing) {
                    $phone['carry'] += $taps / 4 * (0.5 + lcg_value());
                    $count = min(20, (int) $phone['carry']);
                    $phone['carry'] -= $count;
                }
                // a hello every 5 seconds, spread over the phones
                if ($count || $round % 20 === $phone['hello']) {
                    $pending[] = $client->request('POST', $url.'/play/taps', ['json' => ['phone' => $phone['phone'], 'team' => $phone['team'], 'taps' => $count]]);
                    ++$stats['sent'];
                }
            }
            unset($phone);

            // collects the answers until the next quarter of a second
            $next += 0.25;
            $pending = $this->collect($client, $pending, $next, $stats);
            if (0 < $wait = $next - microtime(true)) {
                usleep((int) (1e6 * $wait));
            }

            if (0 === $round % 4) {
                $io->writeln(\sprintf('%s  %-5s  sent %5d  ok %5d  failed %4d  %5.1f ms avg', date('H:i:s'), $room['phase'] ?? '?', $stats['sent'], $stats['ok'], $stats['failed'], $stats['ok'] ? 1000 * $stats['time'] / $stats['ok'] : 0));
                $stats = ['sent' => 0, 'ok' => 0, 'failed' => 0, 'time' => 0.0];
            }
        }

        $this->collect($client, $pending, microtime(true) + 5, $stats);

        return Command::SUCCESS;
    }

    /**
     * @param list<ResponseInterface>                             $pending
     * @param array{sent: int, ok: int, failed: int, time: float} $stats
     *
     * @return list<ResponseInterface> What is still pending
     */
    private function collect(HttpClientInterface $client, array $pending, float $until, array &$stats): array
    {
        $responses = [];
        foreach ($pending as $response) {
            $responses[spl_object_id($response)] = $response;
        }

        foreach ($client->stream($responses, max(0.01, $until - microtime(true))) as $response => $chunk) {
            try {
                if ($chunk->isTimeout()) {
                    if (microtime(true) >= $until) {
                        break;
                    }
                    continue;
                }
                // a 503 when the room worker restarts: counted, not thrown
                if ($chunk->isFirst()) {
                    $response->getStatusCode();
                }
                if ($chunk->isLast()) {
                    200 === $response->getStatusCode() ? ++$stats['ok'] : ++$stats['failed'];
                    $stats['time'] += $response->getInfo('total_time');
                    unset($responses[spl_object_id($response)]);
                }
            } catch (ExceptionInterface) {
                ++$stats['failed'];
                unset($responses[spl_object_id($response)]);
            }
            if (microtime(true) >= $until) {
                break;
            }
        }

        return array_values($responses);
    }
}
