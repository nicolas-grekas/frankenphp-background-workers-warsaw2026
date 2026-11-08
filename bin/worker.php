<?php

// The entry point of the background workers of the Caddyfile: it boots the
// kernel and runs the service named after the worker, see App\Worker.

use App\Kernel;
use App\Worker\BackgroundWorkers;

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static function (array $context): Closure {
    $kernel = new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
    $kernel->boot();
    $workers = $kernel->getContainer()->get(BackgroundWorkers::class);

    return static function () use ($workers): void {
        $handle = new FrankenPHP\WorkerHandle();
        $workers->run($handle->getName(), $handle);
    };
};
