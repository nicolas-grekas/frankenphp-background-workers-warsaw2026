<?php

namespace App\Room;

/**
 * Outside FrankenPHP, LiveRoom reads a room nobody joined yet: the namespace
 * of the caller is searched before the global one.
 */
function frankenphp_get_vars(string $namespace): array
{
    return ['run' => 'ab12'] + (new Room())->snapshot(1_800_000_000);
}

namespace App\Tests\Controller;

use App\Room\Room;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PlayControllerTest extends WebTestCase
{
    public function testThePageWaitsForTheRace()
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/play');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('[data-action="tap"]'));
        $this->assertSame('/.well-known/mercure?match=room', $crawler->filter('#play')->attr('data-hub'));
        $this->assertSame('lobby', json_decode($crawler->filter('#play')->attr('data-room'), true)['phase']);
        $this->assertResponseHeaderSame('Cache-Control', 'max-age=10, public', 'the same page for every phone');
    }

    /**
     * The whole room, for the pages that can't reach the hub.
     */
    public function testTheRoomAsJson()
    {
        $client = static::createClient();
        $client->request('GET', '/room.json');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Cache-Control', 'max-age=1, public');
        $room = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame(Room::TARGET, $room['target']);
        $this->assertArrayHasKey('timeline', $room);
    }

    /**
     * Totals are checked before any task is sent to the room worker.
     */
    public function testInvalidTotalsAreRefused()
    {
        $client = static::createClient();

        foreach ([
            ['phone' => '', 'race' => 1.5, 'total' => 1],
            ['phone' => 'a', 'race' => 1.5, 'total' => -1],
            ['phone' => 'a', 'race' => 1.5, 'total' => 100_001],
            ['phone' => 'a', 'race' => -1, 'total' => 1],
            ['phone' => str_repeat('a', 65), 'race' => 1.5, 'total' => 1],
        ] as $batch) {
            $client->jsonRequest('POST', '/play/taps', $batch);
            $this->assertResponseStatusCodeSame(422, json_encode($batch));
        }
    }
}
