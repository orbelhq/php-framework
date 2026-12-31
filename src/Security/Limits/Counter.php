<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use DateTimeImmutable;

/** @internal */
interface Counter
{
    /** Counts one more request and gives the total at once: another request cannot come between the two. */
    public function count(Limit $limit, string $key, DateTimeImmutable $now): Quota;
}
