<?php

declare(strict_types=1);

namespace Printshop\Printing\Domain;

use Orbel\Domain\AggregateRoot;

final class Printer extends AggregateRoot
{
    private const string ONLY = '01941f29-7c00-7000-8000-000000000001';

    private function __construct(public readonly PrinterId $id, public private(set) PrinterState $state) {}

    public static function install(): self
    {
        return new self(self::only(), PrinterState::Ready);
    }

    public static function only(): PrinterId
    {
        return new PrinterId(self::ONLY);
    }

    public function change(PrinterState $state): void
    {
        $this->state = $state;
    }
}
