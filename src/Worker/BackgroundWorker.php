<?php

namespace App\Worker;

use FrankenPHP\WorkerHandle;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The loop of a background worker of the Caddyfile. Its service is tagged
 * with the name of the worker, #[AsTaggedItem('firehose')] for the worker
 * named firehose, which bin/worker.php runs, see BackgroundWorkers.
 */
#[AutoconfigureTag]
interface BackgroundWorker
{
    public function run(WorkerHandle $handle): void;
}
