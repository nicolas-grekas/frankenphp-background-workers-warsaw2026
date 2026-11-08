<?php

namespace App\Tests\Wiki;

use App\Wiki\AnalysisArchive;
use App\Wiki\PageAnalyzer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PageAnalyzerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/analyses-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    private function analyzer(MockHttpClient $client): PageAnalyzer
    {
        return new PageAnalyzer($client, new AnalysisArchive($this->directory, new Filesystem()));
    }

    public function testReport()
    {
        $client = new MockHttpClient([
            new JsonMockResponse(['query' => ['pages' => [[
                'title' => 'PHP',
                'revisions' => [
                    ['user' => 'alice', 'timestamp' => '2026-11-07T10:00:00Z', 'size' => 1200],
                    ['user' => 'bob', 'timestamp' => '2026-11-06T10:00:00Z', 'size' => 1100],
                    ['user' => 'alice', 'timestamp' => '2026-10-01T10:00:00Z', 'size' => 1000],
                ],
            ]]]]),
            new JsonMockResponse(['items' => [['views' => 10], ['views' => 32]]]),
        ]);
        $steps = [];

        $report = $this->analyzer($client)->analyze('en.wikipedia.org', 'PHP', static function (int $progress, string $step) use (&$steps): bool {
            $steps[] = $progress;

            return true;
        }, new \DateTimeImmutable('2026-11-07', new \DateTimeZone('UTC')));

        $this->assertSame([10, 55, 90], $steps);
        $this->assertSame(3, $report['revisions']);
        $this->assertSame('2026-10-01T10:00:00Z', $report['since']);
        $this->assertSame(2, $report['editors']);
        $this->assertSame([['user' => 'alice', 'edits' => 2], ['user' => 'bob', 'edits' => 1]], $report['topEditors']);
        $this->assertSame([1000, 1100, 1200], $report['size']);
        $this->assertSame([1, 1], \array_slice($report['editsPerDay'], -2));
        $this->assertSame([10, 32], $report['views']);
        $this->assertSame('https://en.wikipedia.org/wiki/PHP', $report['url']);
    }

    public function testStopsWhenTheSenderLeft()
    {
        $client = new MockHttpClient([new JsonMockResponse(['query' => ['pages' => [['title' => 'PHP', 'revisions' => []]]]])]);

        $this->assertNull($this->analyzer($client)->analyze('en.wikipedia.org', 'PHP', static fn (int $progress): bool => $progress < 50));
        $this->assertSame(1, $client->getRequestsCount());
    }

    public function testMissingPage()
    {
        $client = new MockHttpClient([new JsonMockResponse(['query' => ['pages' => [['title' => 'Nope', 'missing' => true]]]])]);

        $this->expectExceptionMessage('No page "Nope" on en.wikipedia.org');
        $this->analyzer($client)->analyze('en.wikipedia.org', 'Nope', static fn (): bool => true);
    }

    public function testTheArchiveWhenTheNetworkIsDown()
    {
        $analyzer = $this->analyzer(new MockHttpClient([
            new JsonMockResponse(['query' => ['pages' => [['title' => 'PHP', 'revisions' => [['user' => 'alice', 'timestamp' => '2026-11-07T10:00:00Z', 'size' => 1200]]]]]]),
            new JsonMockResponse(['items' => [['views' => 10]]]),
        ]));
        $this->assertSame(1, $analyzer->analyze('en.wikipedia.org', 'PHP', static fn (): bool => true)['revisions']);

        $steps = [];
        $offline = $this->analyzer(new MockHttpClient([new MockResponse('', ['error' => 'Could not resolve host']), new MockResponse('', ['error' => 'Could not resolve host'])]));
        $report = $offline->analyze('en.wikipedia.org', 'PHP', static function (int $progress, string $step) use (&$steps): bool {
            $steps[] = $step;

            return true;
        });

        $this->assertTrue($report['archived']);
        $this->assertSame(1, $report['revisions']);
        $this->assertSame('The network is down, here is the last report archived', end($steps));

        $this->expectException(\Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface::class);
        $offline->analyze('en.wikipedia.org', 'Symfony', static fn (): bool => true);
    }

    public function testWikisWithoutPageViews()
    {
        $client = new MockHttpClient([
            new JsonMockResponse(['query' => ['pages' => [['title' => 'Q42', 'revisions' => []]]]]),
            new MockResponse('', ['http_code' => 404]),
        ]);

        $report = $this->analyzer($client)->analyze('www.wikidata.org', 'Q42', static fn (): bool => true);
        $this->assertNull($report['views']);
    }
}
