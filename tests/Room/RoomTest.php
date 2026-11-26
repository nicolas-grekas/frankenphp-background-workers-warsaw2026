<?php

namespace App\Tests\Room;

use App\Room\Room;
use PHPUnit\Framework\TestCase;

final class RoomTest extends TestCase
{
    private const NOW = 1_800_000_000.0;
    private const RACE = self::NOW + Room::COUNTDOWN;

    public function testTotalsCountOnlyForTheRace()
    {
        $room = new Room();
        $this->assertSame(0, $room->tap('a', 0.0, 5, self::NOW), 'in the lobby');

        $room->start(self::NOW, 60);
        $this->assertSame(0, $room->tap('a', self::RACE, 5, self::NOW + 1), 'during the countdown');
        $this->assertSame(5, $room->tap('a', self::RACE, 5, self::RACE));
        $this->assertSame(3, $room->tap('b', self::RACE, 3, self::RACE + 1));
        $this->assertSame(0, $room->tap('c', self::RACE - 100, 3, self::RACE + 1), 'another race');

        $snapshot = $room->snapshot(self::RACE + 2);
        $this->assertSame(8, $snapshot['taps']);
        $this->assertSame(3, $snapshot['phones']);
    }

    /**
     * A total sent twice, or lost before the next one, changes nothing.
     */
    public function testATotalCountsOnce()
    {
        $room = new Room();
        $room->start(self::NOW, 60);

        $this->assertSame(10, $room->tap('a', self::RACE, 10, self::RACE + 1));
        $this->assertSame(10, $room->tap('a', self::RACE, 10, self::RACE + 2), 'sent again');
        $this->assertSame(10, $room->tap('a', self::RACE, 7, self::RACE + 2), 'an older one, late');
        $this->assertSame(30, $room->tap('a', self::RACE, 30, self::RACE + 3), 'one got lost before');
        $this->assertSame(30, $room->snapshot(self::RACE + 3)['taps']);
    }

    public function testATapCapPerPhoneAndSecondOfRace()
    {
        $room = new Room();
        $room->start(self::NOW, 60);

        $this->assertSame(2 * Room::MAX_TAPS_PER_SECOND, $room->tap('a', self::RACE, 1000, self::RACE + 1), 'a second, and one of slack');
        $this->assertSame(4 * Room::MAX_TAPS_PER_SECOND, $room->tap('a', self::RACE, 1000, self::RACE + 3));
    }

    /**
     * The last totals come after the end: they count for a few seconds.
     */
    public function testTotalsCountPastTheEnd()
    {
        $room = new Room();
        $room->start(self::NOW, 10);
        $room->tap('a', self::RACE, 100, self::RACE + 5);

        $room->tick(self::RACE + 11);
        $this->assertSame('race', $room->phase(), 'still taking the last totals');
        $this->assertSame(200, $room->tap('a', self::RACE, 200, self::RACE + 11));
        $this->assertSame(275, $room->tap('a', self::RACE, 300, self::RACE + 12), 'no more than in the 10 seconds of the race');

        $this->assertSame(275, $room->tap('a', self::RACE, 300, self::RACE + 10 + Room::GRACE), 'too late');
        $room->tick(self::RACE + 10 + Room::GRACE);
        $this->assertSame('over', $room->phase());
        $this->assertSame(275, $room->snapshot(self::RACE + 30)['taps']);
    }

    /**
     * Each tap counts as a change, and Wikipedia makes about 40 a second.
     */
    public function testTapsInSecondsOfWikipedia()
    {
        $room = new Room();
        $room->start(self::NOW, 60);
        $room->tap('a', self::RACE, 20, self::RACE + 1);

        $this->assertSame(0.5, $room->snapshot(self::RACE + 1)['wikiSeconds']);
    }

    public function testThePhonesFollowingTheHubCountAsIn()
    {
        $room = new Room();
        $room->tap('a', 0.0, 0, self::NOW);
        $this->assertSame(1, $room->snapshot(self::NOW)['phones'], 'a hello of a simulated phone');

        $room->following(250);
        $this->assertSame(250, $room->snapshot(self::NOW)['phones']);

        $room->following(null);
        $this->assertSame(1, $room->snapshot(self::NOW)['phones'], 'the hub can\'t tell');
    }

    /**
     * About SENDS_PER_SECOND sends a second, whatever the number of phones.
     */
    public function testThePhonesSendAsOftenAsTheRoomCanTake()
    {
        $room = new Room();
        $this->assertSame(Room::SEND_EVERY[0], $room->sendEvery(), 'a few phones');

        $room->following(4 * Room::SENDS_PER_SECOND);
        $this->assertSame(4.0, $room->sendEvery());
        $this->assertSame(4.0, $room->snapshot(self::NOW)['sendEvery']);

        $room->following(100 * Room::SENDS_PER_SECOND);
        $this->assertSame(Room::SEND_EVERY[1], $room->sendEvery(), 'never longer than that');
    }

    public function testTheRaceEndsAndPhonesLeave()
    {
        $room = new Room();
        $room->start(self::NOW, 10);
        $room->tap('a', 0.0, 0, self::RACE + 4);

        $room->tick(self::RACE + 5);
        $this->assertSame('race', $room->phase());
        $this->assertSame(1, $room->snapshot(self::RACE + 5)['phones']);

        $room->tick(self::RACE + 10 + Room::GRACE);
        $this->assertSame('over', $room->phase());
        $this->assertSame(1, $room->snapshot(self::RACE + 10 + Room::GRACE)['phones'], 'between two hellos');

        $room->tick(self::RACE + 4 + Room::PHONE_TIMEOUT + 1);
        $this->assertSame(0, $room->snapshot(self::RACE + 30)['phones'], 'silent for longer than between two hellos');
    }

    public function testTheBestRaceIsTheRecord()
    {
        $room = new Room();
        $this->race($room, self::NOW, 400);
        $record = $room->record();
        $this->assertSame(['seconds' => 10.0, 'taps' => 400, 'phones' => 20, 'at' => self::RACE + 60, 'beat' => null], $record);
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
        $room->tap('a', self::RACE, 5, self::RACE);

        $room->reset();

        $snapshot = $room->snapshot(self::NOW + 10);
        $this->assertSame('lobby', $snapshot['phase']);
        $this->assertSame(0, $snapshot['taps']);
        $this->assertNull($snapshot['record']);
        $this->assertSame(0, $room->tap('a', self::RACE, 5, self::RACE + 1), 'no race anymore');
    }

    public function testRatesAndPeaks()
    {
        $room = new Room();
        $room->start(self::NOW, 60);
        foreach ([4, 8, 6, 2, 10] as $i => $taps) {
            $room->tap("phone-$i", self::RACE, $taps, self::RACE + $i);
            $room->countTask();
            $room->tick(self::RACE + $i + 0.25);
        }

        $snapshot = $room->snapshot(self::RACE + 5);
        $this->assertSame(8 + 6 + 2 + 10, $snapshot['rate'], 'the last 4 quarters of a second');
        $this->assertSame(4, $snapshot['tasksRate']);
        $this->assertSame(26, $snapshot['peaks']['rate']);
        $this->assertSame(5, $snapshot['peaks']['phones']);
    }

    /**
     * The next run resumes the race from the snapshot of the previous one,
     * the total of each phone included.
     */
    public function testResumesFromItsSnapshot()
    {
        $room = new Room(['seconds' => 10.0, 'taps' => 400, 'phones' => 20, 'at' => self::NOW - 1000, 'beat' => null]);
        $room->start(self::NOW, 60);
        $room->tap('a', self::RACE, 16, self::RACE + 1);
        $room->countTask();
        $room->tick(self::RACE + 1);

        $resumed = Room::fromSnapshot($room->snapshot(self::RACE + 1));
        $snapshot = $resumed->snapshot(self::RACE + 2);

        $this->assertSame('race', $snapshot['phase']);
        $this->assertSame(16, $snapshot['taps']);
        $this->assertSame(0.4, $snapshot['wikiSeconds']);
        $this->assertSame(10.0, $snapshot['record']['seconds']);
        $this->assertSame(1, $snapshot['tasks']);
        $this->assertSame(2, $snapshot['runs']);
        $this->assertSame(16, $resumed->tap('a', self::RACE, 16, self::RACE + 2), 'sent again after the restart');
        $this->assertSame(20, $resumed->tap('a', self::RACE, 20, self::RACE + 3), 'still racing');
        $this->assertSame(20, $resumed->snapshot(self::RACE + 3)['taps']);
    }

    /**
     * A snapshot published by a version of this code that remembered less.
     */
    public function testResumesFromAnOlderSnapshotInTheLobby()
    {
        $resumed = Room::fromSnapshot(['phase' => 'race', 'target' => 3600, 'runs' => 3, 'tasks' => 12, 'timeline' => [1, 2], 'tasksTimeline' => [1, 1]]);
        $snapshot = $resumed->snapshot(self::NOW);

        $this->assertSame('lobby', $snapshot['phase'], 'no totals of the phones');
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

    public function testWhatPhonesAndScreensGet()
    {
        $room = new Room();
        $room->start(self::NOW, 60);
        $room->tap('a', self::RACE, 5, self::RACE);
        $snapshot = ['run' => 'ab12'] + $room->snapshot(self::RACE);

        $this->assertSame(['run', 'now', 'phase', 'startsAt', 'endsAt', 'closesAt', 'sendEvery', 'target', 'wikiRate', 'taps', 'wikiSeconds', 'phones', 'rate', 'record', 'newRecord', 'lights'], array_keys(Room::forPhones($snapshot)));
        $this->assertSame(self::RACE + 60 + Room::GRACE, Room::forPhones($snapshot)['closesAt']);
        $this->assertSame(['a' => 5], $snapshot['counted'], 'for the next run');
        $this->assertArrayNotHasKey('counted', Room::forScreen($snapshot), 'one entry per phone, which screens don\'t need');
    }

    /**
     * A race of 60 seconds, its taps spread over 20 phones within their cap,
     * then its end once its last totals had time to come.
     */
    private function race(Room $room, float $now, int $taps): void
    {
        $room->start($now, 60);
        $totals = array_fill(0, 20, 0);
        for ($second = 1; $taps > 0; ++$second) {
            for ($phone = 0; $phone < 20 && $taps > 0; ++$phone) {
                $add = min(20, $taps);
                $totals[$phone] += $add;
                $taps -= $add;
                $room->tap("phone-$phone", $now + Room::COUNTDOWN, $totals[$phone], $now + Room::COUNTDOWN + $second);
            }
            $room->tick($now + Room::COUNTDOWN + $second + 0.5);
        }
        $room->tick($now + Room::COUNTDOWN + 60 + Room::GRACE);
    }
}
