<?php

namespace App\Controller;

use App\Wiki\Firehose;
use App\Wiki\LiveStats;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    public function __construct(
        private readonly LiveStats $stats,
    ) {
    }

    #[Route('/', name: 'dashboard', methods: ['GET'])]
    public function index(): Response
    {
        $start = hrtime(true);
        $snapshot = $this->stats->snapshot();
        $readIn = (hrtime(true) - $start) / 1000;

        return $this->render('dashboard.html.twig', [
            'snapshot' => $snapshot,
            'read_in' => $readIn,
            'topic' => Firehose::TOPIC,
        ]);
    }

    #[Route('/stats.json', name: 'stats', methods: ['GET'])]
    public function stats(): JsonResponse
    {
        return new JsonResponse($this->stats->snapshot());
    }
}
