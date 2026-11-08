<?php

namespace App\Room;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The answers of a phone to the poll.
 */
final class Vote
{
    /**
     * @param list<int> $choices
     */
    public function __construct(
        #[Assert\NotBlank, Assert\Length(max: 64)]
        public readonly string $phone,
        #[Assert\Count(max: 16), Assert\Unique, Assert\All([new Assert\Type('int'), new Assert\Range(min: 0, max: 15)])]
        public readonly array $choices = [],
    ) {
    }
}
