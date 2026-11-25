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
