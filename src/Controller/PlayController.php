<?php

namespace App\Controller;

use App\Room\LiveRoom;
use App\Room\Room;
use App\Room\RoomTasks;
use App\Room\RoomWorker;
use App\Room\TapBatch;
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

    /**
     * The same page for every phone, which the hub brings up to date: caches
     * in front of the app may keep it a few seconds, so that a room scanning
     * the QR code at once doesn't reach PHP once per phone.
     */
    #[Route('/play', name: 'play', methods: ['GET'])]
    public function play(): Response
    {
        return $this->render('play.html.twig', [
            'room' => Room::forPhones($this->room->snapshot()),
            'topic' => RoomWorker::TOPIC,
        ])->setPublic()->setMaxAge(10);
    }

    /**
     * Counts the total of a phone: a task for the room worker, which owns the
     * scores. When it can't pick the task up in time, the phone sends its
     * total again later.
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
     * The room, for the pages that can't reach the hub.
     */
    #[Route('/room.json', name: 'room', methods: ['GET'])]
    public function room(): JsonResponse
    {
        // the same for everyone, for a second
        return (new JsonResponse(Room::forScreen($this->room->snapshot())))->setPublic()->setMaxAge(1);
    }
}
