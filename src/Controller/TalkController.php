<?php

namespace App\Controller;

use App\Talk\Deck;
use App\Wiki\Firehose;
use App\Wiki\LiveStats;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The talk, served by the app it is about.
 */
#[Route('/talk')]
final class TalkController extends AbstractController
{
    public function __construct(
        private readonly LiveStats $stats,
    ) {
    }

    #[Route('', name: 'talk', methods: ['GET'])]
    public function deck(Request $request, Deck $deck): Response
    {
        return $this->render('talk/deck.html.twig', [
            'slides' => $deck->slides(),
            'presenter' => $request->query->has('presenter'),
            'topic' => Firehose::TOPIC,
        ]);
    }

    /**
     * How long reading the snapshot takes this very request.
     */
    #[Route('/probe', name: 'talk_probe', methods: ['GET'])]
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
    #[Route('/threads', name: 'talk_threads', methods: ['GET'])]
    public function threads(HttpClientInterface $httpClient, #[Autowire('%app.admin_url%')] string $adminUrl): JsonResponse
    {
        $threads = $httpClient->request('GET', $adminUrl.'/frankenphp/threads', ['timeout' => 2])->toArray()['ThreadDebugStates'] ?? [];

        return new JsonResponse(array_map(static fn (array $thread): array => [
            'role' => match (true) {
                str_ends_with($thread['Name'], '/public/index.php') => 'symfony',
                str_ends_with($thread['Name'], '/bin/worker.php') => 'background',
                default => 'regular',
            },
            'busy' => $thread['IsBusy'],
            'state' => $thread['State'],
            'requests' => $thread['RequestCount'],
            'memory' => $thread['MemoryUsage'],
        ], $threads));
    }
}
