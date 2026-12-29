<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\AggregateRoot;
use stdClass;

final class Alarm extends AggregateRoot
{
    public function __construct(public readonly string $id) {}

    public function ring(): void
    {
        $this->record(new stdClass());
    }
}
