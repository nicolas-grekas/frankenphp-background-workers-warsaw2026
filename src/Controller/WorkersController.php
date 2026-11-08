<?php

namespace App\Controller;

use App\Talk\AdminApi;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class WorkersController extends AbstractController
{
    /**
     * Restarts every worker through the admin API of FrankenPHP, as a deploy
     * would: the pages keep reading the last snapshot meanwhile. Only the
     * stage can: the room is full of developers.
     */
    #[Route('/workers/restart', name: 'workers_restart', methods: ['POST'])]
    #[IsGranted('ROLE_STAGE')]
    public function restart(AdminApi $admin): JsonResponse
    {
        $admin->restartWorkers();

        return new JsonResponse(['restarting' => true], Response::HTTP_ACCEPTED);
    }
}
