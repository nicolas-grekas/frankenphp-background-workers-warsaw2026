<?php

namespace App\Wiki;

/**
 * Outside FrankenPHP, LiveStats reads the snapshot of a firehose that just
 * started: the namespace of the caller is searched before the global one.
 */
function frankenphp_get_vars(string $namespace): array
{
    return (new EditStats(1_800_000_000))->snapshot(1_800_000_000);
}

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DashboardControllerTest extends WebTestCase
{
    public function testDashboardTellsHowItIsBuilt()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('#how'));
        $this->assertCount(1, $crawler->filter('#restart'));
        $this->assertStringContainsString('background worker', $crawler->filter('.lede')->text());
    }

    /**
     * The talk opens on the intro, then asks how you would build it.
     */
    public function testIntroDoesNotTellHowItIsBuilt()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/', ['intro' => 1]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('#app[data-intro]'));
        $this->assertCount(0, $crawler->filter('#how'));
        $this->assertCount(0, $crawler->filter('#restart'));
        $this->assertCount(0, $crawler->filter('[data-live="run"]'));
        $this->assertStringNotContainsString('worker', $crawler->filter('#app')->text());
    }
}
