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
 */
final class Room
{
    /** The quarters of a second the worker publishes at, which the rates count in */
    public const BUCKETS_PER_SECOND = 4;

    /** Seconds of "3, 2, 1" before a race */
    public const COUNTDOWN = 3;

    /** Taps a phone may count per second: past that, it's a script, not a thumb */
    public const MAX_TAPS_PER_SECOND = 25;

    /** The Wikipedia time a race aims at, in seconds: an hour */
    public const TARGET = 3600;

    /** About the changes a second of Wikimedia's wikis: what a tap is worth, the same for every race */
    public const WIKI_RATE = 40.0;

    private const PHASES = ['lobby', 'race', 'over', 'lights'];

    /** Seconds after which a phone that stopped sending counts as gone */
    public const PHONE_TIMEOUT = 20;

    /** Buckets in the timeline: a minute */
    private const TIMELINE = 240;

    private string $phase = 'lobby';
    private float $startsAt = 0;
    private float $endsAt = 0;
    private int $taps = 0;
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

    /** @var array<string, array{seen: float, second: int, count: int}> The phones that sent taps or hellos */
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
     * Resumes from the snapshot of the previous run: the phones say hello
     * again within seconds, the rest carries on. The snapshot of a version of
     * this code that remembered less resumes in the lobby.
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

        if (!isset($snapshot['target']) || !\in_array($snapshot['phase'] ?? null, self::PHASES, true)) {
            return $room;
        }

        $room->phase = $snapshot['phase'];
        $room->startsAt = $snapshot['startsAt'];
        $room->endsAt = $snapshot['endsAt'];
        $room->taps = $snapshot['taps'];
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
     * Counts the taps of a phone, a hello when there are none.
     *
     * @return int The taps counted
     */
    public function tap(string $phone, int $taps, float $now): int
    {
        $second = (int) $now;
        $state = $this->phones[$phone] ?? ['second' => $second, 'count' => 0];
        if ($state['second'] !== $second) {
            $state = ['second' => $second, 'count' => 0];
        }

        if (!$this->racing($now)) {
            $taps = 0;
        }
        $taps = max(0, min($taps, self::MAX_TAPS_PER_SECOND - $state['count']));

        $this->phones[$phone] = ['seen' => $now, 'second' => $second, 'count' => $state['count'] + $taps];
        $this->taps += $taps;
        $this->bucketTaps += $taps;

        return $taps;
    }

    /**
     * The phones following the room on the hub, tapping or not: they count
     * as in. A phone counts as long as it sends taps or hellos too, for when
     * the hub can't tell, and for the simulated phones, which don't follow it.
     */
    public function following(?int $phones): void
    {
        $this->following = $phones;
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
     * Closes the current quarter of a second, and the race when it's time:
     * the best one is the record.
     */
    public function tick(float $now): void
    {
        $this->timeline[] = $this->bucketTaps;
        $this->tasksTimeline[] = $this->bucketTasks;
        array_splice($this->timeline, 0, max(0, \count($this->timeline) - self::TIMELINE));
        array_splice($this->tasksTimeline, 0, max(0, \count($this->tasksTimeline) - self::TIMELINE));
        $this->bucketTaps = $this->bucketTasks = 0;

        foreach ($this->phones as $phone => $state) {
            if ($state['seen'] < $now - self::PHONE_TIMEOUT) {
                unset($this->phones[$phone]);
            }
        }

        if ($this->racing($now)) {
            $this->peaks['rate'] = max($this->peaks['rate'], self::perSecond($this->timeline));
            $this->peaks['tasks'] = max($this->peaks['tasks'], self::perSecond($this->tasksTimeline));
            $this->peaks['phones'] = max($this->peaks['phones'], $this->phoneCount());
        } elseif ('race' === $this->phase && $now >= $this->endsAt) {
            $this->phase = 'over';
            $seconds = $this->wikiSeconds();
            if ($this->taps && $seconds > ($this->record['seconds'] ?? 0)) {
                $this->record = ['seconds' => $seconds, 'taps' => $this->taps, 'phones' => $this->peaks['phones'], 'at' => $this->endsAt, 'beat' => $this->record['seconds'] ?? null];
            }
        }
    }

    /**
     * What readers get: the phones, the deck, and the next run.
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
        ];
    }

    /**
     * The part of a snapshot phones need, a few hundred bytes four times a
     * second for each of them.
     *
     * @param array<string, mixed> $snapshot
     *
     * @return array<string, mixed>
     */
    public static function forPhones(array $snapshot): array
    {
        return array_intersect_key($snapshot, array_flip(['run', 'now', 'phase', 'startsAt', 'endsAt', 'target', 'wikiRate', 'taps', 'wikiSeconds', 'phones', 'record', 'newRecord', 'lights']));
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

    private function racing(float $now): bool
    {
        return 'race' === $this->phase && $now >= $this->startsAt && $now < $this->endsAt;
    }

    /**
     * @param list<int> $buckets
     */
    private static function perSecond(array $buckets): int
    {
        return array_sum(\array_slice($buckets, -self::BUCKETS_PER_SECOND));
    }
}
