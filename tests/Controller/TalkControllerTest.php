<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class TalkControllerTest extends WebTestCase
{
    public function testTheTalk()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/talk');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('title', 'The PHP runtime I want to see');
        $this->assertSame('talk', $crawler->filter('#deck')->attr('data-name'));
        $this->assertSame('40', $crawler->filter('#deck')->attr('data-minutes'));
    }

    /**
     * The warmup of the opening: its own slides, its own clock.
     */
    public function testTheWarmup()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/warmup');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('title', 'Out-edit Wikipedia');
        $this->assertSame('warmup', $crawler->filter('#deck')->attr('data-name'));
        $this->assertSame('7', $crawler->filter('#deck')->attr('data-minutes'));
        $this->assertCount(5, $crawler->filter('.viewport .slide'));
        $this->assertSame(['race', 'lobby', 'lights'], array_keys(json_decode($crawler->filter('#deck')->attr('data-stage'), true)));
    }
}
