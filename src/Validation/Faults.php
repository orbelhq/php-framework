<?php

declare(strict_types=1);

namespace Orbel\Validation;

/** @internal */
final class Faults
{
    private const int MAX = 100;

    /** @var list<Fault> */
    public private(set) array $all = [];

    public function add(Fault $fault): void
    {
        if (count($this->all) < self::MAX) {
            $this->all[] = $fault;
        }
    }
}
