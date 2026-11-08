<?php

namespace App\Controller;

use App\Wiki\PageAnalysis;
use App\Wiki\PageQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\EventStreamResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ServerEvent;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

final class AnalyzeController extends AbstractController
{
    /**
     * Streams the analysis of a page as server-sent events, while a thread of
     * the analyzer worker runs it.
     */
    #[Route('/analyze', name: 'analyze', methods: ['GET'])]
    public function analyze(
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] PageQuery $page,
        PageAnalysis $analysis,
    ): EventStreamResponse {
        return new EventStreamResponse(static function () use ($page, $analysis): \Generator {
            try {
                foreach ($analysis->follow($page->domain, $page->title) as $update) {
                    $type = match (true) {
                        isset($update['report']) => 'report',
                        isset($update['error']) => 'failure',
                        default => 'progress',
                    };
                    yield new ServerEvent(json_encode($update, \JSON_THROW_ON_ERROR), type: $type);
                }
            } catch (\RuntimeException $e) {
                // no thread picked the task up in time, or the worker let go of it
                yield new ServerEvent(json_encode(['error' => $e->getMessage()], \JSON_THROW_ON_ERROR), type: 'failure');
            }

            yield new ServerEvent('{}', type: 'end');
        });
    }
}
