<?php

declare(strict_types=1);

namespace Circle\Labels\Application;

final readonly class LeftHand
{
    public function __construct(private RightHand $other) {}

    public function print(): string
    {
        return $this->other->print();
    }
}
