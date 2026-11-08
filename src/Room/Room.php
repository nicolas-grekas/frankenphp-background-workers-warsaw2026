<?php

namespace App\Room;

/**
 * What the room worker remembers: the phones of the audience, their teams and
 * the race. The worker advances it with each task and each quarter of a
 * second, and publishes it as a snapshot, from which its next run resumes.
 */
final class Room
{
    /** The quarters of a second the worker publishes at, which the rates count in */
    public const BUCKETS_PER_SECOND = 4;

    /** Seconds of "3, 2, 1" before a race */
    public const COUNTDOWN = 3;

    /** Taps a phone may count per second: past that, it's a script, not a thumb */
    public const MAX_TAPS_PER_SECOND = 25;

    /** Seconds after which a silent phone counts as gone, phones say hello every 5 */
    private const PHONE_TIMEOUT = 6;

    /** Buckets in the timeline: a minute */
    private const TIMELINE = 240;

    private string $phase = 'lobby';
    private float $startsAt = 0;
    private float $endsAt = 0;
    /** @var list<int> */
    private array $scores;
    /** @var list<int> */
    private array $taps;
    /** @var list<int> taps per bucket */
    private array $timeline = [];
    /** @var list<int> tasks per bucket */
    private array $tasksTimeline = [];
    private int $tasks = 0;
    private int $runs = 1;
    /** Runs that started during the race: the deploys it went through */
    private int $restarts = 0;
    /** @var array{rate: int, tasks: int, phones: int} */
    private array $peaks = ['rate' => 0, 'tasks' => 0, 'phones' => 0];

    /** @var array<string, array{team: int, seen: float, second: int, count: int}> */
    private array $phones = [];
    private int $bucketTaps = 0;
    private int $bucketTasks = 0;

    /**
     * @param list<array{name: string, color: string}> $teams
     */
    public function __construct(
        private readonly array $teams,
    ) {
        $this->scores = $this->taps = array_fill(0, \count($teams), 0);
    }

    /**
     * Resumes from the snapshot of the previous run: the phones say hello
     * again within seconds, the rest carries on.
     *
     * @param array<string, mixed>                     $snapshot
     * @param list<array{name: string, color: string}> $teams
     */
    public static function fromSnapshot(array $snapshot, array $teams): self
    {
        $room = new self($teams);
        $room->runs = $snapshot['runs'] + 1;
        $room->tasks = $snapshot['tasks'];
        $room->timeline = $snapshot['timeline'];
        $room->tasksTimeline = $snapshot['tasksTimeline'];

        // a deploy can change the teams, the race then starts over
        if (array_column($snapshot['teams'], 'name') !== array_column($teams, 'name')) {
            return $room;
        }

        $room->phase = $snapshot['phase'];
        $room->startsAt = $snapshot['startsAt'];
        $room->endsAt = $snapshot['endsAt'];
        $room->scores = array_column($snapshot['teams'], 'score');
        $room->taps = array_column($snapshot['teams'], 'taps');
        $room->peaks = $snapshot['peaks'];
        $room->restarts = $snapshot['restarts'] + ('race' === $room->phase ? 1 : 0);

        return $room;
    }

    /**
     * Starts a race after the countdown: the scores start from zero.
     */
    public function start(float $now, int $seconds): void
    {
        $this->phase = 'race';
        $this->startsAt = $now + self::COUNTDOWN;
        $this->endsAt = $this->startsAt + $seconds;
        $this->scores = $this->taps = array_fill(0, \count($this->teams), 0);
        $this->peaks = ['rate' => 0, 'tasks' => 0, 'phones' => 0];
        $this->restarts = 0;
    }

    /**
     * Back to waiting, the scores of the last race stay on screen.
     */
    public function lobby(): void
    {
        $this->phase = 'lobby';
    }

    /**
     * Counts the taps of a phone, a hello when there are none.
     *
     * @return int The taps counted
     */
    public function tap(string $phone, int $team, int $taps, float $now): int
    {
        if (!isset($this->teams[$team])) {
            return 0;
        }

        $second = (int) $now;
        $state = $this->phones[$phone] ?? ['second' => $second, 'count' => 0];
        if ($state['second'] !== $second) {
            $state = ['second' => $second, 'count' => 0];
        }

        if (!$this->racing($now)) {
            $taps = 0;
        }
        $taps = max(0, min($taps, self::MAX_TAPS_PER_SECOND - $state['count']));

        $this->phones[$phone] = ['team' => $team, 'seen' => $now] + ['second' => $second, 'count' => $state['count'] + $taps];
        $this->taps[$team] += $taps;
        $this->scores[$team] += Rules::points($taps);
        $this->bucketTaps += $taps;

        return $taps;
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

    public function score(int $team): int
    {
        return $this->scores[$team] ?? 0;
    }

    /**
     * Closes the current quarter of a second.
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
            $this->peaks['phones'] = max($this->peaks['phones'], \count($this->phones));
        } elseif ('race' === $this->phase && $now >= $this->endsAt) {
            $this->phase = 'over';
        }
    }

    /**
     * What readers get: the phones, the deck, and the next run.
     *
     * @return array<string, mixed>
     */
    public function snapshot(float $now): array
    {
        $phones = array_count_values(array_column($this->phones, 'team'));
        $teams = [];
        foreach ($this->teams as $i => $team) {
            $teams[] = $team + [
                'score' => $this->scores[$i],
                'taps' => $this->taps[$i],
                'phones' => $phones[$i] ?? 0,
            ];
        }

        return [
            'now' => $now,
            'phase' => $this->phase,
            'startsAt' => $this->startsAt,
            'endsAt' => $this->endsAt,
            'points' => Rules::points(1),
            'teams' => $teams,
            'phones' => \count($this->phones),
            'taps' => array_sum($this->taps),
            'rate' => self::perSecond($this->timeline),
            'timeline' => $this->timeline,
            'tasks' => $this->tasks,
            'tasksRate' => self::perSecond($this->tasksTimeline),
            'tasksTimeline' => $this->tasksTimeline,
            'peaks' => $this->peaks,
            'runs' => $this->runs,
            'restarts' => $this->restarts,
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
        return array_intersect_key($snapshot, array_flip(['run', 'now', 'phase', 'startsAt', 'endsAt', 'points', 'phones'])) + [
            'teams' => array_map(static fn (array $team): array => array_intersect_key($team, array_flip(['name', 'color', 'score'])), $snapshot['teams']),
        ];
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
