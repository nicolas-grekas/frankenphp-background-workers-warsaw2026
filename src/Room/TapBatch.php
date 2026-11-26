<?php

namespace App\Room;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The total of a phone for a race, identified by its start. A hello of the
 * simulated phones has neither.
 */
final class TapBatch
{
    public function __construct(
        #[Assert\NotBlank, Assert\Length(max: 64)]
        public readonly string $phone,
        #[Assert\PositiveOrZero]
        public readonly float $race = 0,
        #[Assert\Range(min: 0, max: 100_000)]
        public readonly int $total = 0,
    ) {
    }
}
