<?php

namespace App\Room;

use App\Wiki\Firehose;
use App\Worker\BackgroundWorker;
use FrankenPHP\ReceivedTaskHandle;
use FrankenPHP\WorkerHandle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * The background worker of the audience: phones send their taps as tasks, the
 * deck sends the cues of the stage, and it publishes the room four times a
 * second, as the "room" vars and to the Mercure hub. One thread owns the
 * count: no lock, no Redis. The record also goes to disk, to outlive the
 * server.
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

    /** When the phones last got the room, and in which phase of which race */
    private float $phonesAt = 0;
    private string $phonesGot = '';
    /** @var array{humans: int, bots: int} The changes of Wikipedia since the phones last got the room */
    private array $lights = ['humans' => 0, 'bots' => 0];

    public function __construct(
        private readonly RecordStore $records,
        private readonly HubSubscribers $subscribers,
    ) {
    }

    public function run(WorkerHandle $handle): void
    {
        $run = bin2hex(random_bytes(2));
        $room = $this->resume();
        $record = $room->record();
        $every = 1 / Room::BUCKETS_PER_SECOND;

        // every namespace is published before the first tick()
        $this->publish($handle, $room, $run, true);
        $next = microtime(true) + $every;
        $counted = 0.0;

        // waits for the next task, the drain, or the next quarter of a second
        while ($handle->tick(max(0.0, $next - microtime(true)))) {
            while ($task = $handle->receive()) {
                $this->handle($room, $task);
            }

            if (($now = microtime(true)) >= $next) {
                // the phones in the room, from the hub they follow, once a second
                if ($now >= $counted + 1) {
                    $room->following($this->subscribers->count(self::TOPIC));
                    $counted = $now;
                }
                $room->tick($now);
                $this->countChanges($room);
                $this->publish($handle, $room, $run);
                // a late loop skips the quarters it missed instead of catching up
                $next += $every;
                if ($next < $now) {
                    $next = $now + $every;
                }
            }

            // a new record, or none after a reset
            if ($room->record() !== $record) {
                $this->records->save($record = $room->record());
            }
        }

        // drained: a restart, a deploy, the shutdown; the next run resumes from here
        $this->publish($handle, $room, $run, true);
    }

    private function resume(): Room
    {
        try {
            // after a restart, the snapshot the previous run published last
            $snapshot = frankenphp_get_vars(self::VARS);
        } catch (\LogicException) {
            // the first run of the server: nothing published yet, but maybe a record
            return new Room($this->records->load());
        }

        return Room::fromSnapshot($snapshot);
    }

    /**
     * While the phones light up, the changes of Wikipedia since the last
     * quarter of a second, read from the vars of the firehose.
     */
    private function countChanges(Room $room): void
    {
        if ('lights' !== $room->phase()) {
            $this->counted = null;
            $this->lights = ['humans' => 0, 'bots' => 0];

            return;
        }

        $wiki = frankenphp_get_vars(Firehose::VARS);
        $changes = null !== $this->counted && $this->counted['run'] === $wiki['run'] ? max(0, $wiki['total'] - $this->counted['total']) : 0;
        $this->counted = ['run' => $wiki['run'], 'total' => $wiki['total']];

        // the last minute tells humans from bots
        $humans = (int) round($changes * $wiki['humans'] / max(1, $wiki['humans'] + $wiki['bots']));
        $room->changes($humans, $changes - $humans);
        $this->lights['humans'] += $humans;
        $this->lights['bots'] += $changes - $humans;
    }

    private function handle(Room $room, ReceivedTaskHandle $task): void
    {
        $room->countTask();
        $payload = $task->getPayload();
        $now = microtime(true);

        if (self::PLAY === $task->getNamespace()) {
            // the total the race counted, and when to send the next one
            $task->complete(['counted' => $room->tap($payload['phone'], $payload['race'], $payload['total'], $now), 'next' => $room->sendEvery()]);

            return;
        }

        match ($payload['action']) {
            'race' => $room->start($now, $payload['seconds']),
            'lobby' => $room->lobby(),
            'lights' => $room->lights(),
            'reset' => $room->reset(),
            default => null,
        };
        $task->complete(['phase' => $room->phase()]);
    }

    /**
     * The room for the next run and the requests, and for the deck, four times
     * a second. Phones get it once a second, and at once when the phase or the
     * race changes: each update costs the hub some CPU for each phone, and
     * phones move their clocks themselves in between.
     */
    private function publish(WorkerHandle $handle, Room $room, string $run, bool $phones = false): void
    {
        $now = microtime(true);
        $snapshot = ['run' => $run] + $room->snapshot($now);
        $handle->setVars(self::VARS, $snapshot);
        $got = $snapshot['phase'].' '.$snapshot['startsAt'];

        try {
            mercure_publish(self::SCREEN_TOPIC, json_encode(Room::forScreen($snapshot), \JSON_THROW_ON_ERROR), type: 'room');
            if ($phones || $got !== $this->phonesGot || $now >= $this->phonesAt + 1) {
                // the lights of the whole second
                mercure_publish(self::TOPIC, json_encode(['lights' => $this->lights] + Room::forPhones($snapshot), \JSON_THROW_ON_ERROR), type: 'room');
                $this->phonesAt = $now;
                $this->phonesGot = $got;
                $this->lights = ['humans' => 0, 'bots' => 0];
            }
        } catch (\RuntimeException) {
            // no hub: phones and the deck poll /room.json instead
        }
    }
}
