<?php

namespace App\Controller;

use App\Room\RoomTasks;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The cues of the deck for the room: open the poll, start a race, light the
 * phones up, back to the lobby.
 */
final class StageController extends AbstractController
{
    #[Route('/stage/{action}', name: 'stage', requirements: ['action' => 'race|lobby|poll|lights'], methods: ['POST'])]
    #[IsGranted('ROLE_STAGE')]
    public function cue(string $action, RoomTasks $tasks, #[MapQueryParameter] int $seconds = 60): JsonResponse
    {
        return new JsonResponse($tasks->stage($action, max(5, min(300, $seconds))));
    }
}
