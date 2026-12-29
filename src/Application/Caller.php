<?php

declare(strict_types=1);

namespace Orbel\Application;

use DateTimeImmutable;

final readonly class Caller
{
    /** @internal */
    public function __construct(public DateTimeImmutable $now) {}
}
