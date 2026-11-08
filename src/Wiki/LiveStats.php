<?php

namespace App\Wiki;

/**
 * The aggregates the firehose worker publishes, read from memory.
 */
final class LiveStats
{
    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return frankenphp_get_vars(Firehose::VARS);
    }
}
