<?php

declare(strict_types=1);

namespace Energy\Meters\Domain;

use Orbel\Domain\AggregateRoot;

/** Only the main meter has a state. */
final class Meter extends AggregateRoot
{
    private function __construct(public readonly MeterId $id, public private(set) MeterState $state) {}

    public static function install(): self
    {
        return new self(self::main(), MeterState::Ready);
    }

    public static function main(): MeterId
    {
        return new MeterId('main');
    }

    public function change(MeterState $state): void
    {
        $this->state = $state;
    }
}
