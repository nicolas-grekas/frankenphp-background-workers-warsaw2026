<?php

namespace App\Room;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The taps of a phone during the last quarter of a second, none for a hello.
 */
final class TapBatch
{
    public function __construct(
        #[Assert\NotBlank, Assert\Length(max: 64)]
        public readonly string $phone,
        #[Assert\Range(min: 0, max: 15)]
        public readonly int $team,
        #[Assert\Range(min: 0, max: 20)]
        public readonly int $taps,
    ) {
    }
}
