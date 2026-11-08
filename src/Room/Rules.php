<?php

namespace App\Room;

/**
 * The rules of the race. The talk changes them while the room plays, then
 * deploys: the workers restart, and the scores carry on.
 */
final class Rules
{
    /** What a tap is worth */
    private const POINTS_PER_TAP = 1;

    public static function points(int $taps): int
    {
        return $taps * self::POINTS_PER_TAP;
    }
}
