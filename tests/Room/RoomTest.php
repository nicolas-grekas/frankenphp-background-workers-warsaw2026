<?php

namespace App\Tests\Room;

use App\Room\Room;
use PHPUnit\Framework\TestCase;

final class RoomTest extends TestCase
{
    private const TEAMS = [['name' => 'Orange', 'color' => '#f80'], ['name' => 'Blue', 'color' => '#08f']];
    private const NOW = 1_800_000_000.0;

    public function testTapsCountOnlyDuringTheRace()
    {
        $room = new Room(self::TEAMS);
        $this->assertSame(0, $room->tap('a', 0, 5, self::NOW), 'in the lobby');

        $room->start(self::NOW, 60);
        $this->assertSame(0, $room->tap('a', 0, 5, self::NOW + 1), 'during the countdown');
        $this->assertSame(5, $room->tap('a', 0, 5, self::NOW + Room::COUNTDOWN));
        $this->assertSame(3, $room->tap('b', 1, 3, self::NOW + Room::COUNTDOWN + 1));
        $this->assertSame(0, $room->tap('a', 0, 5, self::NOW + Room::COUNTDOWN + 60), 'after the end');

        $snapshot = $room->snapshot(self::NOW + 10);
        $this->assertSame([5, 3], array_column($snapshot['teams'], 'score'));
        $this->assertSame(8, $snapshot['taps']);
        $this->assertSame(2, $snapshot['phones']);
    }

    public function testATapCapPerPhoneAndSecond()
    {
        $room = new Room(self::TEAMS);
        $room->start(self::NOW - Room::COUNTDOWN, 60);

        $this->assertSame(20, $room->tap('a', 0, 20, self::NOW));
        $this->assertSame(Room::MAX_TAPS_PER_SECOND - 20, $room->tap('a', 0, 20, self::NOW + 0.5));
        $this->assertSame(20, $room->tap('a', 0, 20, self::NOW + 1), 'a new second');
        $this->assertSame(0, $room->tap('a', 7, 20, self::NOW + 1), 'no such team');
    }

    public function testTheRaceEndsAndPhonesLeave()
    {
        $room = new Room(self::TEAMS);
        $room->start(self::NOW, 10);
        $room->tap('a', 0, 0, self::NOW + 7);

        $room->tick(self::NOW + 8);
        $this->assertSame('race', $room->phase());
        $this->assertSame(1, $room->snapshot(self::NOW)['phones']);

        $room->tick(self::NOW + Room::COUNTDOWN + 11);
        $this->assertSame('over', $room->phase());
        $this->assertSame(0, $room->snapshot(self::NOW)['phones'], 'silent for more than 6 seconds');
    }

    public function testRatesAndPeaks()
    {
        $room = new Room(self::TEAMS);
        $room->start(self::NOW - Room::COUNTDOWN, 60);
        foreach ([4, 8, 6, 2, 10] as $i => $taps) {
            $room->tap("phone-$i", 0, $taps, self::NOW + $i);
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
        $room = new Room(self::TEAMS);
        $room->start(self::NOW, 60);
        $room->tap('a', 1, 7, self::NOW + Room::COUNTDOWN);
        $room->countTask();
        $room->tick(self::NOW + Room::COUNTDOWN);

        $resumed = Room::fromSnapshot($room->snapshot(self::NOW + 4), self::TEAMS);
        $snapshot = $resumed->snapshot(self::NOW + 5);

        $this->assertSame('race', $snapshot['phase']);
        $this->assertSame([0, 7], array_column($snapshot['teams'], 'score'));
        $this->assertSame(1, $snapshot['tasks']);
        $this->assertSame(2, $snapshot['runs']);
        $this->assertSame(1, $snapshot['restarts']);
        $this->assertSame(7, $resumed->tap('a', 1, 7, self::NOW + 5) + $resumed->score(1) - 14, 'still racing');
    }

    public function testNewTeamsStartOver()
    {
        $room = new Room(self::TEAMS);
        $room->start(self::NOW - Room::COUNTDOWN, 60);
        $room->tap('a', 0, 7, self::NOW);

        $resumed = Room::fromSnapshot($room->snapshot(self::NOW), [['name' => 'Red', 'color' => '#f00']]);

        $this->assertSame('lobby', $resumed->phase());
        $this->assertSame([0], array_column($resumed->snapshot(self::NOW)['teams'], 'score'));
    }

    public function testThePoll()
    {
        $room = new Room(self::TEAMS, ['Redis', 'A queue', 'Cron']);
        $room->vote('a', [0]);
        $this->assertSame(0, $room->snapshot(self::NOW)['poll']['voters'], 'not open yet');

        $room->poll();
        $room->vote('a', [0, 1]);
        $room->vote('b', [0, 7]);
        $room->vote('c', [2]);
        $room->vote('c', [1]);

        $poll = $room->snapshot(self::NOW)['poll'];
        $this->assertSame([2, 2, 0], $poll['answers'], 'a new answer replaces the previous one');
        $this->assertSame(3, $poll['voters']);

        $resumed = Room::fromSnapshot($room->snapshot(self::NOW), self::TEAMS, ['Redis', 'A queue', 'Cron']);
        $this->assertSame([2, 2, 0], $resumed->snapshot(self::NOW)['poll']['answers']);

        $room->poll();
        $this->assertSame(0, $room->snapshot(self::NOW)['poll']['voters'], 'a new poll');
    }

    public function testLights()
    {
        $room = new Room(self::TEAMS);
        $room->lights();
        $room->changes(7, 2);

        $snapshot = $room->snapshot(self::NOW);
        $this->assertSame('lights', $snapshot['phase']);
        $this->assertSame(['humans' => 7, 'bots' => 2], Room::forPhones(['run' => 'ab12'] + $snapshot)['lights']);
    }

    /**
     * A snapshot published by a version of this code that remembered less.
     */
    public function testResumesFromAnOlderSnapshot()
    {
        $snapshot = (new Room(self::TEAMS))->snapshot(self::NOW);
        unset($snapshot['poll'], $snapshot['votes'], $snapshot['lights']);

        $this->assertSame(0, Room::fromSnapshot($snapshot, self::TEAMS, ['Redis'])->snapshot(self::NOW)['poll']['voters']);
    }

    public function testWhatPhonesGet()
    {
        $room = new Room(self::TEAMS);
        $phones = Room::forPhones(['run' => 'ab12'] + $room->snapshot(self::NOW));

        $this->assertSame(['run', 'now', 'phase', 'startsAt', 'endsAt', 'points', 'phones', 'lights', 'teams', 'poll'], array_keys($phones));
        $this->assertArrayNotHasKey('votes', Room::forScreen($room->snapshot(self::NOW)));
        $this->assertSame(['name' => 'Orange', 'color' => '#f80', 'score' => 0], $phones['teams'][0]);
    }
}
