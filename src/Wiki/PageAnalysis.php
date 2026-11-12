<?php

namespace App\Wiki;

use FrankenPHP\SentTaskHandle;

/**
 * Hands the analysis of a page to the analyzer worker, and follows it.
 */
final class PageAnalysis
{
    private const PICKUP_TIMEOUT = 5.0;

    /**
     * @return \Generator<int, array<string, mixed>> The progress of the analysis, then its report or its error
     */
    public function follow(string $domain, string $title): \Generator
    {
        // queues the task and returns: a saturated pool that can't take it in
        // time refuses it, read() throws, nothing piles up past the timeout
        $task = new SentTaskHandle(AnalyzerWorker::TASKS, [
            'domain' => $domain,
            'title' => $title,
        ], pickupTimeout: self::PICKUP_TIMEOUT);

        // dropping the handle, when the browser goes away, abandons the task
        while (null !== $update = $task->read()) {
            yield $update;
        }
    }
}
