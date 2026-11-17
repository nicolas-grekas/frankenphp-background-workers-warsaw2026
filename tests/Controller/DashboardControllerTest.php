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
    /**
     * The reveal of the talk asks how it's built.
     */
    public function testDashboardTellsHowItIsBuiltWhenAsked()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/', ['how' => 1]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('#how'));
        $this->assertCount(1, $crawler->filter('#restart'));
        $this->assertStringContainsString('background worker', $crawler->filter('.lede')->text());
        $this->assertStringNotContainsString(':2019', $crawler->filter('#how')->html(), 'no admin API on a public server');
    }

    /**
     * Before the reveal, and for anyone opening it, the dashboard doesn't
     * tell how it's built: the talk asks.
     */
    public function testDashboardDoesNotTellHowItIsBuilt()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('#app[data-intro]'));
        $this->assertCount(0, $crawler->filter('#how'));
        $this->assertCount(0, $crawler->filter('#restart'));
        $this->assertCount(0, $crawler->filter('[data-live="run"]'));
        $this->assertStringNotContainsString('worker', $crawler->filter('#app')->text());
    }
}
