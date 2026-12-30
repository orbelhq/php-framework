<?php

declare(strict_types=1);

namespace Printshop\Statistics\Domain;

use Orbel\Domain\AggregateRoot;

final class NoteCount extends AggregateRoot
{
    private function __construct(public readonly NoteCountId $id, public private(set) int $total) {}

    public static function start(NoteCountId $id): self
    {
        return new self($id, 0);
    }

    public function add(): void
    {
        ++$this->total;
    }
}
