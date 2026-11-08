<?php

namespace App\Talk;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The admin API of FrankenPHP, which the app calls from the server side only:
 * it stays bound to localhost, out of reach of the room.
 */
final class AdminApi
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%app.admin_url%')]
        private readonly string $url,
    ) {
    }

    /**
     * @return list<array<string, mixed>> The PHP threads of the process
     */
    public function threads(): array
    {
        return $this->httpClient->request('GET', $this->url.'/frankenphp/threads', ['timeout' => 2])->toArray()['ThreadDebugStates'] ?? [];
    }

    /**
     * The samples of some Prometheus metrics.
     *
     * @return array<string, list<array{labels: array<string, string>, value: float}>> By metric name
     */
    public function metrics(string ...$names): array
    {
        $samples = array_fill_keys($names, []);
        $text = $this->httpClient->request('GET', $this->url.'/metrics', ['timeout' => 2])->getContent();

        foreach (explode("\n", $text) as $line) {
            if (!preg_match('/^(\w+)(?:\{(.*)\})? (\S+)/', $line, $m) || !isset($samples[$m[1]])) {
                continue;
            }
            preg_match_all('/(\w+)="((?:[^"\\\\]|\\\\.)*)"/', $m[2], $labels, \PREG_SET_ORDER);
            $samples[$m[1]][] = [
                'labels' => array_column($labels, 2, 1),
                'value' => (float) $m[3],
            ];
        }

        return $samples;
    }

    /**
     * Restarts every worker, as a deploy would.
     */
    public function restartWorkers(): void
    {
        // the admin API waits for every thread to restart, the one running
        // this request included: fire the call and let it go
        $response = $this->httpClient->request('POST', $this->url.'/frankenphp/workers/restart', ['max_duration' => 0.2]);
        try {
            $response->getStatusCode();
        } catch (TransportExceptionInterface) {
        }
    }
}
