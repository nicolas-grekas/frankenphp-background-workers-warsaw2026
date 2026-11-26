<?php

namespace App\Room;

use FrankenPHP\SentTaskHandle;

/**
 * Sends the room worker what requests have for it: the taps of the phones,
 * the cues of the stage. Requests can't write the room, only ask its owner.
 */
final class RoomTasks
{
    private const PICKUP_TIMEOUT = 3.0;

    /**
     * @return array{counted: int, next: float}
     */
    public function tap(TapBatch $batch): array
    {
        return $this->send(RoomWorker::PLAY, ['phone' => $batch->phone, 'race' => $batch->race, 'total' => $batch->total]);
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
        // queued at once: when the worker lags or restarts past the pickup
        // timeout, the task is refused and the phone sends its taps again
        $task = new SentTaskHandle($namespace, $payload, pickupTimeout: self::PICKUP_TIMEOUT);

        // the worker completes at once, with what the caller shows; a refusal throws
        return $task->read() ?? [];
    }
}
