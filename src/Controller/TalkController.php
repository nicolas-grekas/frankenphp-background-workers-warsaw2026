<?php

namespace App\Controller;

use App\Room\RoomWorker;
use App\Talk\AdminApi;
use App\Talk\Deck;
use App\Wiki\Firehose;
use App\Wiki\LiveStats;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The talk, served by the app it is about, and the warmup of the opening.
 */
final class TalkController extends AbstractController
{
    public function __construct(
        private readonly LiveStats $stats,
        private readonly AdminApi $admin,
    ) {
    }

    #[Route('/talk', name: 'talk', methods: ['GET'])]
    public function deck(Request $request, Deck $deck): Response
    {
        return $this->renderDeck($request, $deck, 'talk', 'The PHP runtime I want to see', 40);
    }

    /**
     * The opening: the room plays, then leaves with the question the talk
     * answers.
     */
    #[Route('/warmup', name: 'warmup', methods: ['GET'])]
    public function warmup(Request $request, Deck $deck): Response
    {
        return $this->renderDeck($request, $deck, 'warmup', 'Out-edit Wikipedia', 7);
    }

    /**
     * How long reading the snapshot takes this very request.
     */
    #[Route('/talk/probe', name: 'talk_probe', methods: ['GET'])]
    public function probe(): JsonResponse
    {
        $start = hrtime(true);
        $snapshot = $this->stats->snapshot();
        $readIn = (hrtime(true) - $start) / 1000;

        return new JsonResponse([
            'readIn' => round($readIn, 1),
            'age' => round(microtime(true) - $snapshot['updatedAt'], 3),
            'run' => $snapshot['run'],
            'total' => $snapshot['total'],
            'bytes' => \strlen(json_encode($snapshot, \JSON_THROW_ON_ERROR)),
        ]);
    }

    /**
     * The threads of the process, by role, from the admin API of FrankenPHP.
     */
    #[Route('/talk/threads', name: 'talk_threads', methods: ['GET'])]
    public function threads(): JsonResponse
    {
        return new JsonResponse(array_map(static fn (array $thread): array => [
            'role' => match (true) {
                str_starts_with($thread['Name'], 'Worker PHP Thread') => 'symfony',
                str_starts_with($thread['Name'], 'Background Worker PHP Thread') => 'background',
                default => 'regular',
            },
            'busy' => $thread['IsBusy'],
            'state' => $thread['State'],
            'requests' => $thread['RequestCount'],
            'memory' => $thread['MemoryUsage'],
        ], $this->admin->threads()));
    }

    /**
     * What the x-ray of the process draws, sampled four times a second: the
     * Symfony threads one by one, the background workers by name, from their
     * metrics.
     */
    #[Route('/talk/xray', name: 'talk_xray', methods: ['GET'])]
    public function xray(): JsonResponse
    {
        // the threads of the HTTP worker, named after its script wherever the app is served from
        $threads = array_filter($this->admin->threads(), static fn (array $thread): bool => str_starts_with($thread['Name'], 'Worker PHP Thread'));
        $metrics = $this->admin->metrics('frankenphp_busy_workers', 'frankenphp_worker_task_count');

        $busy = [];
        foreach ($metrics['frankenphp_busy_workers'] as $sample) {
            $busy[$sample['labels']['worker'] ?? ''] = (int) $sample['value'];
        }
        $tasks = [];
        foreach ($metrics['frankenphp_worker_task_count'] as $sample) {
            $tasks[$sample['labels']['worker'] ?? ''][$sample['labels']['outcome'] ?? ''] = (int) $sample['value'];
        }

        return new JsonResponse([
            'threads' => array_values(array_map(static fn (array $thread): array => [
                'busy' => $thread['IsBusy'],
                'state' => $thread['State'],
                'requests' => $thread['RequestCount'],
            ], $threads)),
            'busy' => $busy,
            'tasks' => $tasks,
        ]);
    }

    private function renderDeck(Request $request, Deck $deck, string $name, string $title, int $minutes): Response
    {
        return $this->render('talk/deck.html.twig', [
            'name' => $name,
            'title' => $title,
            'minutes' => $minutes,
            'slides' => $deck->slides($name),
            'presenter' => $request->query->has('presenter'),
            'topics' => [Firehose::TOPIC, RoomWorker::SCREEN_TOPIC],
        ]);
    }
}
