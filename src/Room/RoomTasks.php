<?php

namespace App\Room;

use FrankenPHP\SentTaskHandle;

/**
 * Sends the room worker what requests have for it: the taps and answers of
 * the phones, the cues of the stage. Requests can't write the room, only ask
 * its owner.
 */
final class RoomTasks
{
    private const PICKUP_TIMEOUT = 3.0;

    /**
     * @return array{counted: int, score: int, points: int}
     */
    public function tap(TapBatch $batch): array
    {
        return $this->send(RoomWorker::PLAY, ['type' => 'tap', 'phone' => $batch->phone, 'team' => $batch->team, 'taps' => $batch->taps]);
    }

    /**
     * @return array{phase: string}
     */
    public function vote(Vote $vote): array
    {
        return $this->send(RoomWorker::PLAY, ['type' => 'vote', 'phone' => $vote->phone, 'choices' => $vote->choices]);
    }

    /**
     * @return array{phase: string}
     */
    public function stage(string $action, int $seconds = 0): array
    {
        return $this->send(RoomWorker::STAGE, ['action' => $action, 'seconds' => $seconds]);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function send(string $namespace, array $payload): array
    {
        // waits for the worker to pick the task up: when it lags or restarts,
        // phones wait and send again, nothing piles up
        $task = new SentTaskHandle($namespace, $payload, pickupTimeout: self::PICKUP_TIMEOUT);

        // the worker completes at once, with what the caller shows
        return $task->read() ?? [];
    }
}
