<?php

namespace App\Room;

/**
 * Outside FrankenPHP, LiveRoom reads a room nobody joined yet: the namespace
 * of the caller is searched before the global one.
 */
function frankenphp_get_vars(string $namespace): array
{
    return ['run' => 'ab12'] + (new Room([['name' => 'Orange', 'color' => '#ff8a3d'], ['name' => 'Blue', 'color' => '#4cc9f0']]))->snapshot(1_800_000_000);
}

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PlayControllerTest extends WebTestCase
{
    public function testThePageOffersTheTeams()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/play');

        $this->assertResponseIsSuccessful();
        $this->assertSame(['Orange', 'Blue'], $crawler->filter('[data-team]')->each(static fn ($button) => $button->text()));
        $this->assertSame('/.well-known/mercure?match=room', $crawler->filter('#play')->attr('data-hub'));
    }

    /**
     * Taps are checked before any task is sent to the room worker.
     */
    public function testInvalidTapsAreRefused()
    {
        $client = static::createClient();

        foreach ([
            ['phone' => '', 'team' => 0, 'taps' => 1],
            ['phone' => 'a', 'team' => -1, 'taps' => 1],
            ['phone' => 'a', 'team' => 0, 'taps' => 21],
            ['phone' => str_repeat('a', 65), 'team' => 0, 'taps' => 1],
        ] as $batch) {
            $client->jsonRequest('POST', '/play/taps', $batch);
            $this->assertResponseStatusCodeSame(422, json_encode($batch));
        }
    }

    public function testInvalidAnswersAreRefused()
    {
        $client = static::createClient();

        foreach ([
            ['phone' => '', 'choices' => [0]],
            ['phone' => 'a', 'choices' => [16]],
            ['phone' => 'a', 'choices' => [1, 1]],
            ['phone' => 'a', 'choices' => ['1']],
        ] as $vote) {
            $client->jsonRequest('POST', '/play/vote', $vote);
            $this->assertResponseStatusCodeSame(422, json_encode($vote));
        }
    }
}
