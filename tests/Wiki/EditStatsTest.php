<?php

namespace App\Tests\Wiki;

use App\Wiki\EditStats;
use PHPUnit\Framework\TestCase;

final class EditStatsTest extends TestCase
{
    public function testSnapshot()
    {
        $stats = new EditStats(1000.0);
        $stats->connected();
        $stats->add(self::event('Paris', 'fr.wikipedia.org', 'alice', 100, 250), 1000.2);
        $stats->add(self::event('Paris', 'fr.wikipedia.org', 'bob', 250, 200), 1001.5);
        $stats->add(self::event('Q42', 'www.wikidata.org', 'KrBot', 10, 20, bot: true), 1001.7);
        $stats->add(['type' => 'log', 'server_name' => 'commons.wikimedia.org', 'namespace' => 6, 'bot' => false], 1002.1);

        $snapshot = $stats->snapshot(1003.0);

        $this->assertTrue($snapshot['connected']);
        $this->assertSame(4, $snapshot['total']);
        $this->assertSame(['edit' => 3, 'new' => 0, 'log' => 1, 'categorize' => 0, 'other' => 0], $snapshot['types']);
        $this->assertSame([3, 1], [$snapshot['humans'], $snapshot['bots']]);
        $this->assertSame([1, 2, 1, 0], \array_slice($snapshot['timeline'], -4));
        $this->assertSame(['site' => 'fr.wikipedia.org', 'count' => 2], $snapshot['sites'][0]);

        // bots and Wikidata items stay out of the hot pages
        $this->assertSame([[
            'title' => 'Paris',
            'site' => 'fr.wikipedia.org',
            'url' => 'https://fr.wikipedia.org/wiki/Paris',
            'edits' => 2,
            'editors' => 2,
        ]], $snapshot['hot']);

        $this->assertSame([150, -50], array_column($snapshot['biggest'], 'delta'));
        $this->assertSame(['Q42', 'Paris', 'Paris'], array_column($snapshot['ticker'], 'title'));
    }

    public function testOldChangesExpire()
    {
        $stats = new EditStats(1000.0);
        $stats->add(self::event('Paris', 'fr.wikipedia.org', 'alice', 100, 250), 1000.0);

        $snapshot = $stats->snapshot(1000.0 + EditStats::RATE_WINDOW + 1);
        $this->assertSame(0, $snapshot['humans']);
        $this->assertCount(1, $snapshot['hot']);

        $snapshot = $stats->snapshot(1000.0 + EditStats::PAGE_WINDOW + 1);
        $this->assertSame([], $snapshot['hot']);
        $this->assertSame(1, $snapshot['total']);
    }

    public function testDisconnection()
    {
        $stats = new EditStats(1000.0);
        $stats->connected();
        $stats->disconnected('the stream ended');

        $snapshot = $stats->snapshot(1001.0);
        $this->assertFalse($snapshot['connected']);
        $this->assertSame(1, $snapshot['reconnects']);
        $this->assertSame('the stream ended', $snapshot['error']);
    }

    private static function event(string $title, string $site, string $user, int $old, int $new, bool $bot = false): array
    {
        return [
            'type' => 'edit',
            'namespace' => 0,
            'title' => $title,
            'server_name' => $site,
            'user' => $user,
            'bot' => $bot,
            'length' => ['old' => $old, 'new' => $new],
            'meta' => ['uri' => "https://$site/wiki/$title"],
        ];
    }
}
