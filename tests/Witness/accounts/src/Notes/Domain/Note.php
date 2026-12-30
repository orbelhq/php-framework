<?php

declare(strict_types=1);

namespace Accounts\Notes\Domain;

use Orbel\Domain\AggregateRoot;

final class Note extends AggregateRoot
{
    public function __construct(
        public readonly NoteId $id,
        public readonly string $ownerId,
        public readonly string $text,
    ) {}
}
