<?php

namespace App\Tests\Talk;

use App\Talk\AdminApi;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AdminApiTest extends TestCase
{
    public function testMetrics()
    {
        $text = <<<'TEXT'
            # HELP frankenphp_busy_workers Number of busy PHP workers for this worker
            # TYPE frankenphp_busy_workers gauge
            frankenphp_busy_workers{worker="analyzer"} 2
            frankenphp_busy_workers{worker="room"} 0
            frankenphp_worker_task_count{outcome="completed",worker="room"} 1234
            frankenphp_total_threads 16
            TEXT;
        $admin = new AdminApi(new MockHttpClient(static function (string $method, string $url) use ($text) {
            self::assertSame('http://localhost:2019/metrics', $url);

            return new MockResponse($text);
        }), 'http://localhost:2019');

        $this->assertSame([
            'frankenphp_busy_workers' => [
                ['labels' => ['worker' => 'analyzer'], 'value' => 2.0],
                ['labels' => ['worker' => 'room'], 'value' => 0.0],
            ],
            'frankenphp_worker_task_count' => [
                ['labels' => ['outcome' => 'completed', 'worker' => 'room'], 'value' => 1234.0],
            ],
        ], $admin->metrics('frankenphp_busy_workers', 'frankenphp_worker_task_count'));
    }
}
