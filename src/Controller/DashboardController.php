<?php

namespace App\Controller;

use App\Wiki\Firehose;
use App\Wiki\LiveStats;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    public function __construct(
        private readonly LiveStats $stats,
    ) {
    }

    /**
     * With ?intro, the page leaves out what tells how it's built: the talk
     * opens on it, and asks how you would build it.
     */
    #[Route('/', name: 'dashboard', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $start = hrtime(true);
        $snapshot = $this->stats->snapshot();
        $readIn = (hrtime(true) - $start) / 1000;

        return $this->render('dashboard.html.twig', [
            'snapshot' => $snapshot,
            'read_in' => $readIn,
            'topic' => Firehose::TOPIC,
            'intro' => $request->query->has('intro'),
        ]);
    }

    #[Route('/stats.json', name: 'stats', methods: ['GET'])]
    public function stats(): JsonResponse
    {
        return new JsonResponse($this->stats->snapshot());
    }
}
