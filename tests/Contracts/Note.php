<?php

declare(strict_types=1);

namespace Orbel\Tests\Contracts;

use DateTimeImmutable;
use Orbel\Data\Model;
use Orbel\Data\Unique;

/**
 * A model with a field of each type that a table stores.
 */
#[Model]
final readonly class Note
{
    public int $id;

    #[Unique]
    public string $title;

    public bool $pinned;

    public ?float $weight;

    public ?NoteLevel $level;

    /** @var list<string>|null */
    public ?array $words;

    public ?DateTimeImmutable $read_at;

    /** A word of SQL is a name like another. */
    public ?int $order;
}
