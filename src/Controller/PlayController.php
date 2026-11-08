<?php

namespace App\Controller;

use App\Room\LiveRoom;
use App\Room\Room;
use App\Room\RoomTasks;
use App\Room\RoomWorker;
use App\Room\TapBatch;
use App\Room\Vote;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The page the room opens on its phones, and where their taps go.
 */
final class PlayController extends AbstractController
{
    public function __construct(
        private readonly LiveRoom $room,
    ) {
    }

    #[Route('/play', name: 'play', methods: ['GET'])]
    public function play(): Response
    {
        return $this->render('play.html.twig', [
            'room' => Room::forPhones($this->room->snapshot()),
            'topic' => RoomWorker::TOPIC,
        ]);
    }

    /**
     * Counts the taps of a phone: a task for the room worker, which owns the
     * scores. When it can't pick the task up in time, the phone sends the
     * taps again with its next batch.
     */
    #[Route('/play/taps', name: 'play_taps', methods: ['POST'])]
    public function taps(#[MapRequestPayload] TapBatch $batch, RoomTasks $tasks): JsonResponse
    {
        try {
            return new JsonResponse($tasks->tap($batch));
        } catch (\RuntimeException) {
            return new JsonResponse(['counted' => 0], Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    /**
     * Records the answers of a phone to the poll, which replace its previous
     * ones.
     */
    #[Route('/play/vote', name: 'play_vote', methods: ['POST'])]
    public function vote(#[MapRequestPayload] Vote $vote, RoomTasks $tasks): JsonResponse
    {
        try {
            return new JsonResponse($tasks->vote($vote));
        } catch (\RuntimeException) {
            return new JsonResponse(['phase' => null], Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    /**
     * The room, for the pages that can't reach the hub.
     */
    #[Route('/room.json', name: 'room', methods: ['GET'])]
    public function room(): JsonResponse
    {
        return new JsonResponse(Room::forScreen($this->room->snapshot()));
    }
}
