<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use DateTimeImmutable;
use Orbel\Data\Model;

#[Model]
final readonly class Product
{
    public int $id;

    public string $name;

    public bool $available;

    public Status $status;

    /** @var list<string> */
    public array $tags;

    public DateTimeImmutable $createdAt;
}
