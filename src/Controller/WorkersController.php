<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class WorkersController extends AbstractController
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%app.admin_url%')]
        private readonly string $adminUrl,
    ) {
    }

    /**
     * Restarts every worker through the admin API of FrankenPHP, as a deploy
     * would: the pages keep reading the last snapshot meanwhile.
     */
    #[Route('/workers/restart', name: 'workers_restart', methods: ['POST'])]
    public function restart(): JsonResponse
    {
        // the admin API waits for every thread to restart, the one running
        // this request included: fire the call and let it go
        $response = $this->httpClient->request('POST', $this->adminUrl.'/frankenphp/workers/restart', ['max_duration' => 0.2]);
        try {
            $response->getStatusCode();
        } catch (TransportExceptionInterface) {
        }

        return new JsonResponse(['restarting' => true], Response::HTTP_ACCEPTED);
    }
}
