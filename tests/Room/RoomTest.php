<?php

namespace App\Tests\Room;

use App\Room\Room;
use PHPUnit\Framework\TestCase;

final class RoomTest extends TestCase
{
    private const NOW = 1_800_000_000.0;

    public function testTapsCountOnlyDuringTheRace()
    {
        $room = new Room();
        $this->assertSame(0, $room->tap('a', 5, self::NOW), 'in the lobby');

        $room->start(self::NOW, 60);
        $this->assertSame(0, $room->tap('a', 5, self::NOW + 1), 'during the countdown');
        $this->assertSame(5, $room->tap('a', 5, self::NOW + Room::COUNTDOWN));
        $this->assertSame(3, $room->tap('b', 3, self::NOW + Room::COUNTDOWN + 1));
        $this->assertSame(0, $room->tap('a', 5, self::NOW + Room::COUNTDOWN + 60), 'after the end');

        $snapshot = $room->snapshot(self::NOW + 10);
        $this->assertSame(8, $snapshot['taps']);
        $this->assertSame(2, $snapshot['phones']);
    }

    public function testATapCapPerPhoneAndSecond()
    {
        $room = new Room();
        $room->start(self::NOW - Room::COUNTDOWN, 60);

        $this->assertSame(20, $room->tap('a', 20, self::NOW));
        $this->assertSame(Room::MAX_TAPS_PER_SECOND - 20, $room->tap('a', 20, self::NOW + 0.5));
        $this->assertSame(20, $room->tap('a', 20, self::NOW + 1), 'a new second');
    }

    /**
     * Each tap counts as a change, and Wikipedia makes about 40 a second.
     */
    public function testTapsInSecondsOfWikipedia()
    {
        $room = new Room();
        $room->start(self::NOW - Room::COUNTDOWN, 60);
        $room->tap('a', 20, self::NOW);

        $this->assertSame(0.5, $room->snapshot(self::NOW)['wikiSeconds']);
    }

    public function testThePhonesFollowingTheHubCountAsIn()
    {
        $room = new Room();
        $room->tap('a', 0, self::NOW);
        $this->assertSame(1, $room->snapshot(self::NOW)['phones'], 'a hello of a simulated phone');

        $room->following(250);
        $this->assertSame(250, $room->snapshot(self::NOW)['phones']);

        $room->following(null);
        $this->assertSame(1, $room->snapshot(self::NOW)['phones'], 'the hub can\'t tell');
    }

    public function testTheRaceEndsAndPhonesLeave()
    {
        $room = new Room();
        $room->start(self::NOW, 10);
        $room->tap('a', 0, self::NOW + 7);

        $room->tick(self::NOW + 8);
        $this->assertSame('race', $room->phase());
        $this->assertSame(1, $room->snapshot(self::NOW)['phones']);

        $room->tick(self::NOW + Room::COUNTDOWN + 11);
        $this->assertSame('over', $room->phase());
        $this->assertSame(1, $room->snapshot(self::NOW)['phones'], 'between two hellos');

        $room->tick(self::NOW + 7 + Room::PHONE_TIMEOUT + 1);
        $this->assertSame(0, $room->snapshot(self::NOW)['phones'], 'silent for longer than between two hellos');
    }

    public function testTheBestRaceIsTheRecord()
    {
        $room = new Room();
        $this->race($room, self::NOW, 400);
        $record = $room->record();
        $this->assertSame(['seconds' => 10.0, 'taps' => 400, 'phones' => 20, 'at' => self::NOW + Room::COUNTDOWN + 60, 'beat' => null], $record);
        $this->assertTrue($room->snapshot(self::NOW + 100)['newRecord']);

        $this->race($room, self::NOW + 100, 200);
        $this->assertSame($record, $room->record(), 'a slower race');
        $this->assertFalse($room->snapshot(self::NOW + 200)['newRecord']);

        $this->race($room, self::NOW + 200, 800);
        $this->assertSame(20.0, $room->record()['seconds']);
        $this->assertSame(10.0, $room->record()['beat']);
        $this->assertTrue($room->snapshot(self::NOW + 300)['newRecord']);

        $room->lights();
        $this->assertFalse($room->snapshot(self::NOW + 300)['newRecord'], 'past the results');
    }

    public function testResetForgetsTheRaceAndTheRecord()
    {
        $room = new Room(['seconds' => 10.0, 'taps' => 400, 'phones' => 20, 'at' => self::NOW - 1000, 'beat' => null]);
        $room->start(self::NOW, 60);
        $room->tap('a', 5, self::NOW + Room::COUNTDOWN);

        $room->reset();

        $snapshot = $room->snapshot(self::NOW + 10);
        $this->assertSame('lobby', $snapshot['phase']);
        $this->assertSame(0, $snapshot['taps']);
        $this->assertNull($snapshot['record']);
        $this->assertSame(0, $room->tap('a', 5, self::NOW + Room::COUNTDOWN + 1), 'no race anymore');
    }

    public function testRatesAndPeaks()
    {
        $room = new Room();
        $room->start(self::NOW - Room::COUNTDOWN, 60);
        foreach ([4, 8, 6, 2, 10] as $i => $taps) {
            $room->tap("phone-$i", $taps, self::NOW + $i);
            $room->countTask();
            $room->tick(self::NOW + $i + 0.25);
        }

        $snapshot = $room->snapshot(self::NOW + 5);
        $this->assertSame(8 + 6 + 2 + 10, $snapshot['rate'], 'the last 4 quarters of a second');
        $this->assertSame(4, $snapshot['tasksRate']);
        $this->assertSame(26, $snapshot['peaks']['rate']);
        $this->assertSame(5, $snapshot['peaks']['phones']);
    }

    /**
     * The next run resumes the race from the snapshot of the previous one.
     */
    public function testResumesFromItsSnapshot()
    {
        $room = new Room(['seconds' => 10.0, 'taps' => 400, 'phones' => 20, 'at' => self::NOW - 1000, 'beat' => null]);
        $room->start(self::NOW, 60);
        $room->tap('a', 16, self::NOW + Room::COUNTDOWN);
        $room->countTask();
        $room->tick(self::NOW + Room::COUNTDOWN);

        $resumed = Room::fromSnapshot($room->snapshot(self::NOW + 4));
        $snapshot = $resumed->snapshot(self::NOW + 5);

        $this->assertSame('race', $snapshot['phase']);
        $this->assertSame(16, $snapshot['taps']);
        $this->assertSame(0.4, $snapshot['wikiSeconds']);
        $this->assertSame(10.0, $snapshot['record']['seconds']);
        $this->assertSame(1, $snapshot['tasks']);
        $this->assertSame(2, $snapshot['runs']);
        $this->assertSame(4, $resumed->tap('a', 4, self::NOW + 5), 'still racing');
    }

    /**
     * A snapshot published by a version of this code that remembered less.
     */
    public function testResumesFromAnOlderSnapshotInTheLobby()
    {
        $resumed = Room::fromSnapshot(['phase' => 'poll', 'teams' => [], 'runs' => 3, 'tasks' => 12, 'timeline' => [1, 2], 'tasksTimeline' => [1, 1]]);
        $snapshot = $resumed->snapshot(self::NOW);

        $this->assertSame('lobby', $snapshot['phase']);
        $this->assertSame(4, $snapshot['runs']);
        $this->assertSame(12, $snapshot['tasks']);
        $this->assertNull($snapshot['record']);
    }

    public function testLights()
    {
        $room = new Room();
        $room->lights();
        $room->changes(7, 2);

        $snapshot = $room->snapshot(self::NOW);
        $this->assertSame('lights', $snapshot['phase']);
        $this->assertSame(['humans' => 7, 'bots' => 2], Room::forPhones(['run' => 'ab12'] + $snapshot)['lights']);
    }

    public function testWhatPhonesGet()
    {
        $phones = Room::forPhones(['run' => 'ab12'] + (new Room())->snapshot(self::NOW));

        $this->assertSame(['run', 'now', 'phase', 'startsAt', 'endsAt', 'target', 'wikiRate', 'taps', 'wikiSeconds', 'phones', 'record', 'newRecord', 'lights'], array_keys($phones));
    }

    /**
     * A race of 60 seconds, its taps spread over 20 phones within their cap,
     * then its end.
     */
    private function race(Room $room, float $now, int $taps): void
    {
        $room->start($now, 60);
        for ($second = 0; $taps > 0; ++$second) {
            for ($phone = 0; $phone < 20 && $taps > 0; ++$phone) {
                $taps -= $room->tap("phone-$phone", min(20, $taps), $now + Room::COUNTDOWN + $second);
            }
            $room->tick($now + Room::COUNTDOWN + $second + 0.5);
        }
        $room->tick($now + Room::COUNTDOWN + 60);
    }
}
