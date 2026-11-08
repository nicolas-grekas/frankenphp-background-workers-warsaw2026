<?php

namespace App\Tests\Worker;

use App\Wiki\AnalyzerWorker;
use App\Wiki\Firehose;
use App\Worker\BackgroundWorkers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class BackgroundWorkersTest extends KernelTestCase
{
    /**
     * Each background worker of the Caddyfile has a service by its name.
     */
    public function testWorkersByName()
    {
        $workers = (fn () => $this->workers)->call(static::getContainer()->get(BackgroundWorkers::class));

        $this->assertInstanceOf(Firehose::class, $workers->get('firehose'));
        $this->assertInstanceOf(AnalyzerWorker::class, $workers->get('analyzer'));

        preg_match_all('/^\s*name (\S+)$/m', file_get_contents(\dirname(__DIR__, 2).'/Caddyfile'), $names);
        foreach (array_diff($names[1], ['symfony']) as $name) {
            $this->assertTrue($workers->has($name), $name);
        }
    }
}
