<?php

namespace App\Room;

use App\Wiki\Firehose;
use App\Worker\BackgroundWorker;
use FrankenPHP\ReceivedTaskHandle;
use FrankenPHP\WorkerHandle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The background worker of the audience: phones send their taps and answers
 * as tasks, the deck sends the stage's, and it publishes the room four times a
 * second, as the "room" vars and to the Mercure hub. One thread owns the
 * scores: no lock, no Redis.
 */
#[AsTaggedItem('room')]
final class RoomWorker implements BackgroundWorker
{
    public const VARS = 'room';
    public const PLAY = 'room.play';
    public const STAGE = 'room.stage';

    /** What phones subscribe to */
    public const TOPIC = 'room';
    /** What the deck subscribes to: the whole snapshot */
    public const SCREEN_TOPIC = 'room/screen';

    /** @var array{run: string, total: int}|null The changes of Wikipedia counted last */
    private ?array $counted = null;

    /**
     * @param list<array{name: string, color: string}> $teams
     * @param list<string>                             $options The answers of the poll
     */
    public function __construct(
        #[Autowire('%app.room_teams%')]
        private readonly array $teams,
        #[Autowire('%app.room_poll%')]
        private readonly array $options,
    ) {
    }

    public function run(WorkerHandle $handle): void
    {
        $run = bin2hex(random_bytes(2));
        $room = $this->resume();
        $stream = $handle->getStream();
        $every = 1 / Room::BUCKETS_PER_SECOND;

        // every namespace is published before the first tick()
        $this->publish($handle, $room, $run);
        $next = microtime(true) + $every;

        while ($handle->tick()) {
            while ($task = $handle->receive()) {
                $this->handle($room, $task);
            }

            if (($now = microtime(true)) >= $next) {
                $room->tick($now);
                $this->countChanges($room);
                $this->publish($handle, $room, $run);
                // a late loop skips the quarters it missed instead of catching up
                $next += $every;
                if ($next < $now) {
                    $next = $now + $every;
                }
            }

            // waits for the next task, the drain, or the next quarter of a second
            $read = [$stream];
            $write = $except = null;
            stream_select($read, $write, $except, 0, max(0, (int) (($next - microtime(true)) * 1e6)));
        }

        // drained: a restart, a deploy, the shutdown; the next run resumes from here
        $this->publish($handle, $room, $run);
    }

    private function resume(): Room
    {
        try {
            // after a restart, the snapshot the previous run published last
            $snapshot = frankenphp_get_vars(self::VARS);
        } catch (\LogicException) {
            // the first run: nothing published yet
            return new Room($this->teams, $this->options);
        }

        try {
            return Room::fromSnapshot($snapshot, $this->teams, $this->options);
        } catch (\Throwable) {
            // the snapshot of a version of this code that remembered less
            return new Room($this->teams, $this->options);
        }
    }

    /**
     * While the phones light up, the changes of Wikipedia since the last
     * quarter of a second, read from the vars of the firehose.
     */
    private function countChanges(Room $room): void
    {
        if ('lights' !== $room->phase()) {
            $this->counted = null;

            return;
        }

        $wiki = frankenphp_get_vars(Firehose::VARS);
        $changes = null !== $this->counted && $this->counted['run'] === $wiki['run'] ? max(0, $wiki['total'] - $this->counted['total']) : 0;
        $this->counted = ['run' => $wiki['run'], 'total' => $wiki['total']];

        // the last minute tells humans from bots
        $humans = (int) round($changes * $wiki['humans'] / max(1, $wiki['humans'] + $wiki['bots']));
        $room->changes($humans, $changes - $humans);
    }

    private function handle(Room $room, ReceivedTaskHandle $task): void
    {
        $room->countTask();
        $payload = $task->getPayload();
        $now = microtime(true);

        if (self::PLAY === $task->getNamespace() && 'vote' === $payload['type']) {
            $room->vote($payload['phone'], $payload['choices']);
            $task->complete(['phase' => $room->phase()]);

            return;
        }

        if (self::PLAY === $task->getNamespace()) {
            $taps = $room->tap($payload['phone'], $payload['team'], $payload['taps'], $now);
            $task->complete(['counted' => $taps, 'score' => $room->score($payload['team']), 'points' => Rules::points(1)]);

            return;
        }

        match ($payload['action']) {
            'race' => $room->start($now, $payload['seconds']),
            'lobby' => $room->lobby(),
            'poll' => $room->poll(),
            'lights' => $room->lights(),
            default => null,
        };
        $task->complete(['phase' => $room->phase()]);
    }

    private function publish(WorkerHandle $handle, Room $room, string $run): void
    {
        $snapshot = ['run' => $run] + $room->snapshot(microtime(true));
        $handle->setVars(self::VARS, $snapshot);

        try {
            mercure_publish(self::TOPIC, json_encode(Room::forPhones($snapshot), \JSON_THROW_ON_ERROR), type: 'room');
            mercure_publish(self::SCREEN_TOPIC, json_encode(Room::forScreen($snapshot), \JSON_THROW_ON_ERROR), type: 'room');
        } catch (\RuntimeException) {
            // no hub: phones and the deck poll /room.json instead
        }
    }
}
