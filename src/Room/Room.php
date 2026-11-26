<?php

namespace App\Room;

/**
 * What the room worker remembers: the phones of the audience, the race, and
 * its record. A race gives the whole room a minute to make as much Wikipedia
 * as it can: each tap counts as a change, and Wikimedia's wikis make about 40
 * a second, so a tap is worth a fortieth of a second of Wikipedia. The worker
 * advances the room with each task and each quarter of a second, and
 * publishes it as a snapshot, from which its next run resumes. The phases:
 * lobby, race, over, and lights, when phones light up with the changes of
 * Wikipedia.
 *
 * Phones send their total for the race, not their last taps: a send that is
 * lost or repeated changes nothing, the next one carries the total. They send
 * as often as the room tells them, so that the requests stay about the same
 * whatever the number of phones, and the room counts their totals a few
 * seconds past the end, so that the last taps of the race count too.
 */
final class Room
{
    /** The quarters of a second the worker publishes at, which the rates count in */
    public const BUCKETS_PER_SECOND = 4;

    /** Seconds of "3, 2, 1" before a race */
    public const COUNTDOWN = 3;

    /** Taps a phone may count per second of the race: past that, it's a script, not a thumb */
    public const MAX_TAPS_PER_SECOND = 25;

    /** The Wikipedia time a race aims at, in seconds: an hour */
    public const TARGET = 3600;

    /** About the changes a second of Wikimedia's wikis: what a tap is worth, the same for every race */
    public const WIKI_RATE = 40.0;

    /** Seconds after which a phone that stopped sending counts as gone */
    public const PHONE_TIMEOUT = 20;

    /** The sends a second the room aims at, whatever the number of phones */
    public const SENDS_PER_SECOND = 40;

    /** Bounds of the seconds between two sends of a phone */
    public const SEND_EVERY = [0.5, 10.0];

    /** Seconds past the end during which totals still count: a phone sends its last one within its interval */
    public const GRACE = 12.0;

    private const PHASES = ['lobby', 'race', 'over', 'lights'];

    /** Buckets in the timeline: a minute */
    private const TIMELINE = 240;

    private string $phase = 'lobby';
    private float $startsAt = 0;
    private float $endsAt = 0;
    private int $taps = 0;
    /** @var array<string, int> The total of each phone the race counted */
    private array $counted = [];
    /** @var list<int> taps per bucket */
    private array $timeline = [];
    /** @var list<int> tasks per bucket */
    private array $tasksTimeline = [];
    private int $tasks = 0;
    private int $runs = 1;
    /** @var array{rate: int, tasks: int, phones: int} */
    private array $peaks = ['rate' => 0, 'tasks' => 0, 'phones' => 0];
    /** @var array{humans: int, bots: int} the changes of Wikipedia of the last quarter of a second */
    private array $lights = ['humans' => 0, 'bots' => 0];

    /** @var array<string, float> When each phone that sent a total or a hello was last seen */
    private array $phones = [];
    /** The phones following the room on the hub, when it tells */
    private ?int $following = null;
    private int $bucketTaps = 0;
    private int $bucketTasks = 0;

    /**
     * @param array{seconds: float, taps: int, phones: int, at: float, beat: ?float}|null $record The best race so far, and the one it beat
     */
    public function __construct(
        private ?array $record = null,
    ) {
    }

    /**
     * Resumes from the snapshot of the previous run, the totals of the
     * phones included: a phone that sends its total again adds nothing. The
     * snapshot of a version of this code that remembered less resumes in the
     * lobby.
     *
     * @param array<string, mixed> $snapshot
     */
    public static function fromSnapshot(array $snapshot): self
    {
        $room = new self($snapshot['record'] ?? null);
        $room->runs = ($snapshot['runs'] ?? 0) + 1;
        $room->tasks = $snapshot['tasks'] ?? 0;
        $room->timeline = $snapshot['timeline'] ?? [];
        $room->tasksTimeline = $snapshot['tasksTimeline'] ?? [];

        if (!isset($snapshot['target'], $snapshot['counted']) || !\in_array($snapshot['phase'] ?? null, self::PHASES, true)) {
            return $room;
        }

        $room->phase = $snapshot['phase'];
        $room->startsAt = $snapshot['startsAt'];
        $room->endsAt = $snapshot['endsAt'];
        $room->taps = $snapshot['taps'];
        $room->counted = $snapshot['counted'];
        $room->peaks = $snapshot['peaks'];

        return $room;
    }

    /**
     * Starts a race after the countdown, from zero.
     */
    public function start(float $now, int $seconds): void
    {
        $this->phase = 'race';
        $this->startsAt = $now + self::COUNTDOWN;
        $this->endsAt = $this->startsAt + $seconds;
        $this->taps = 0;
        $this->counted = [];
        $this->peaks = ['rate' => 0, 'tasks' => 0, 'phones' => 0];
    }

    /**
     * Back to waiting, the last race stays on screen.
     */
    public function lobby(): void
    {
        $this->phase = 'lobby';
    }

    /**
     * Forgets the last race and the record: before the opening, after the
     * rehearsals.
     */
    public function reset(): void
    {
        $this->phase = 'lobby';
        $this->startsAt = $this->endsAt = 0;
        $this->taps = 0;
        $this->counted = [];
        $this->peaks = ['rate' => 0, 'tasks' => 0, 'phones' => 0];
        $this->record = null;
    }

    /**
     * The phones light up with the changes of Wikipedia.
     */
    public function lights(): void
    {
        $this->phase = 'lights';
    }

    /**
     * The changes of Wikipedia of the last quarter of a second, while the
     * phones light up.
     */
    public function changes(int $humans, int $bots): void
    {
        $this->lights = ['humans' => $humans, 'bots' => $bots];
    }

    /**
     * Counts the total of a phone for a race, none for a hello. A total never
     * goes down, nor past what a thumb can do since the start.
     *
     * @param float $race The start of the race the phone counted its taps for
     *
     * @return int The total of the phone the race counted
     */
    public function tap(string $phone, float $race, int $total, float $now): int
    {
        $this->phones[$phone] = $now;
        if (0.001 < abs($race - $this->startsAt) || 'race' !== $this->phase) {
            return 0;
        }

        $counted = $this->counted[$phone] ?? 0;
        if ($now < $this->startsAt || $now >= $this->endsAt + self::GRACE) {
            return $counted;
        }

        // a second of slack, for the clock of the phone
        $possible = (int) (self::MAX_TAPS_PER_SECOND * (min($now, $this->endsAt) - $this->startsAt + 1));
        $total = max($counted, min($total, $possible));
        $this->counted[$phone] = $total;
        $this->taps += $total - $counted;
        $this->bucketTaps += $total - $counted;

        return $total;
    }

    /**
     * The phones following the room on the hub, tapping or not: they count
     * as in. A phone counts as long as it sends totals or hellos too, for when
     * the hub can't tell, and for the simulated phones, which don't follow it.
     */
    public function following(?int $phones): void
    {
        $this->following = $phones;
    }

    /**
     * Seconds between two sends of a phone, for the room to get about
     * SENDS_PER_SECOND of them.
     */
    public function sendEvery(): float
    {
        return min(self::SEND_EVERY[1], max(self::SEND_EVERY[0], $this->phoneCount() / self::SENDS_PER_SECOND));
    }

    public function countTask(): void
    {
        ++$this->tasks;
        ++$this->bucketTasks;
    }

    public function phase(): string
    {
        return $this->phase;
    }

    /**
     * @return array{seconds: float, taps: int, phones: int, at: float, beat: ?float}|null
     */
    public function record(): ?array
    {
        return $this->record;
    }

    /**
     * Closes the current quarter of a second, and the race when its last
     * totals had time to come: the best one is the record.
     */
    public function tick(float $now): void
    {
        $this->timeline[] = $this->bucketTaps;
        $this->tasksTimeline[] = $this->bucketTasks;
        array_splice($this->timeline, 0, max(0, \count($this->timeline) - self::TIMELINE));
        array_splice($this->tasksTimeline, 0, max(0, \count($this->tasksTimeline) - self::TIMELINE));
        $this->bucketTaps = $this->bucketTasks = 0;

        foreach ($this->phones as $phone => $seen) {
            if ($seen < $now - self::PHONE_TIMEOUT) {
                unset($this->phones[$phone]);
            }
        }

        if ('race' === $this->phase && $now >= $this->startsAt && $now < $this->endsAt) {
            $this->peaks['rate'] = max($this->peaks['rate'], self::perSecond($this->timeline));
            $this->peaks['tasks'] = max($this->peaks['tasks'], self::perSecond($this->tasksTimeline));
            $this->peaks['phones'] = max($this->peaks['phones'], $this->phoneCount());
        } elseif ('race' === $this->phase && $now >= $this->endsAt + self::GRACE) {
            $this->phase = 'over';
            $seconds = $this->wikiSeconds();
            if ($this->taps && $seconds > ($this->record['seconds'] ?? 0)) {
                $this->record = ['seconds' => $seconds, 'taps' => $this->taps, 'phones' => $this->peaks['phones'], 'at' => $this->endsAt, 'beat' => $this->record['seconds'] ?? null];
            }
        }
    }

    /**
     * What the next run resumes from, and what readers get once
     * forScreen() or forPhones() took what they need.
     *
     * @return array<string, mixed>
     */
    public function snapshot(float $now): array
    {
        return [
            'now' => $now,
            'phase' => $this->phase,
            'startsAt' => $this->startsAt,
            'endsAt' => $this->endsAt,
            'closesAt' => $this->endsAt ? $this->endsAt + self::GRACE : 0.0,
            'sendEvery' => $this->sendEvery(),
            'target' => self::TARGET,
            'wikiRate' => self::WIKI_RATE,
            'taps' => $this->taps,
            'wikiSeconds' => $this->wikiSeconds(),
            'phones' => $this->phoneCount(),
            'rate' => self::perSecond($this->timeline),
            'timeline' => $this->timeline,
            'tasks' => $this->tasks,
            'tasksRate' => self::perSecond($this->tasksTimeline),
            'tasksTimeline' => $this->tasksTimeline,
            'peaks' => $this->peaks,
            'record' => $this->record,
            'newRecord' => 'over' === $this->phase && $this->endsAt === ($this->record['at'] ?? null),
            'runs' => $this->runs,
            'lights' => $this->lights,
            'counted' => $this->counted,
        ];
    }

    /**
     * What the deck and /room.json get: all but the total of each phone.
     *
     * @param array<string, mixed> $snapshot
     *
     * @return array<string, mixed>
     */
    public static function forScreen(array $snapshot): array
    {
        unset($snapshot['counted']);

        return $snapshot;
    }

    /**
     * The part of a snapshot phones need, a few hundred bytes once a second
     * for each of them.
     *
     * @param array<string, mixed> $snapshot
     *
     * @return array<string, mixed>
     */
    public static function forPhones(array $snapshot): array
    {
        return array_intersect_key($snapshot, array_flip(['run', 'now', 'phase', 'startsAt', 'endsAt', 'closesAt', 'sendEvery', 'target', 'wikiRate', 'taps', 'wikiSeconds', 'phones', 'rate', 'record', 'newRecord', 'lights']));
    }

    private function phoneCount(): int
    {
        return max(\count($this->phones), $this->following ?? 0);
    }

    /**
     * The taps of the race, in seconds of Wikipedia.
     */
    private function wikiSeconds(): float
    {
        return $this->taps / self::WIKI_RATE;
    }

    /**
     * @param list<int> $buckets
     */
    private static function perSecond(array $buckets): int
    {
        return array_sum(\array_slice($buckets, -self::BUCKETS_PER_SECOND));
    }
}
