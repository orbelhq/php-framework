<?php

declare(strict_types=1);

namespace Circle\Labels\Application;

final readonly class RightHand
{
    public function __construct(private LeftHand $other) {}

    public function print(): string
    {
        return $this->other->print();
    }
}
