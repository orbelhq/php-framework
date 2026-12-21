<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use DateTimeImmutable;
use Orbel\Data\Model;
use Orbel\Tests\Unit\Database\Status;

#[Model]
final readonly class Gadget
{
    public int $id;

    public float $price;

    public bool $available;

    /** @var list<string> */
    public array $tags;

    public DateTimeImmutable $releasedAt;

    public Status $status;

    public ?string $note;
}
