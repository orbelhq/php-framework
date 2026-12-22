<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use DateTimeImmutable;
use Orbel\Data\Model;

#[Model]
final readonly class Order
{
    public int $id;

    public string $code;

    public ?DateTimeImmutable $paid;
}
