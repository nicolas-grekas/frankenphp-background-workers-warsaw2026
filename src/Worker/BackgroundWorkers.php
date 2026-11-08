<?php

namespace App\Worker;

use FrankenPHP\WorkerHandle;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Runs the background worker a script was started for, by its name.
 */
#[Autoconfigure(public: true)]
final class BackgroundWorkers
{
    public function __construct(
        #[AutowireLocator(BackgroundWorker::class)]
        private readonly ContainerInterface $workers,
    ) {
    }

    public function run(string $name, WorkerHandle $handle): void
    {
        if (!$this->workers->has($name)) {
            throw new \LogicException(\sprintf('No service runs the background worker "%s": tag a %s with #[AsTaggedItem(\'%1$s\')].', $name, BackgroundWorker::class));
        }

        $this->workers->get($name)->run($handle);
    }
}
