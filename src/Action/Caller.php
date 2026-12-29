<?php

declare(strict_types=1);

namespace Orbel\Action;

use DateTimeImmutable;

final readonly class Caller
{
    /** @internal */
    public function __construct(public DateTimeImmutable $now) {}
}
