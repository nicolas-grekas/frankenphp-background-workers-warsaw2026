<?php

namespace App\Room;

/**
 * The room the worker published last, read from memory.
 */
final class LiveRoom
{
    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return frankenphp_get_vars(RoomWorker::VARS);
    }
}
