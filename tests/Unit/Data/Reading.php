<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Model;

#[Model]
final readonly class Reading
{
    public int $count;

    public float $ratio;

    public bool $on;

    /** @var array<mixed> */
    public array $tags;

    public Level $level;

    public string $code;

    public mixed $raw;

    public ?string $note;
}
