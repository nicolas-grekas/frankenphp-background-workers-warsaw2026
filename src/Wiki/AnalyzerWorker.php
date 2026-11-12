<?php

namespace App\Wiki;

use App\Worker\BackgroundWorker;
use FrankenPHP\ReceivedTaskHandle;
use FrankenPHP\WorkerHandle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * The background worker running page analyses: each of its threads takes the
 * tasks sent to "wiki.analyze" and streams their progress back to the sender.
 */
#[AsTaggedItem('analyzer')]
final class AnalyzerWorker implements BackgroundWorker
{
    public const TASKS = 'wiki.analyze';

    public function __construct(
        private readonly PageAnalyzer $analyzer,
    ) {
    }

    public function run(WorkerHandle $handle): void
    {
        $thread = bin2hex(random_bytes(2));

        // waits for a task, or for the drain, which makes tick() return false
        while ($handle->tick(null)) {
            // a wake-up is not a count: take what is queued, until null
            while ($task = $handle->receive()) {
                $this->analyze($task, $thread);
            }
        }
    }

    private function analyze(ReceivedTaskHandle $task, string $thread): void
    {
        ['domain' => $domain, 'title' => $title] = $task->getPayload();

        // false once the sender left: the analysis stops there
        $progress = static fn (int $progress, string $step): bool => $task->update([
            'progress' => $progress,
            'step' => $step,
            'thread' => $thread,
        ]);

        try {
            $report = $this->analyzer->analyze($domain, $title, $progress);
        } catch (\Throwable $e) {
            $task->complete(['error' => $e->getMessage()]);

            return;
        }

        if (null !== $report) {
            $task->complete(['report' => $report + ['thread' => $thread]]);
        }
    }
}
