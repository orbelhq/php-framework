<?php

declare(strict_types=1);

namespace Orbel\Application;

use DateTimeImmutable;

/** Use `$now` rather than a clock: all that the action stores then has the same moment. */
final readonly class Caller
{
    /** @internal */
    public function __construct(public DateTimeImmutable $now) {}
}
