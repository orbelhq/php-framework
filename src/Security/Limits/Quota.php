<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

/**
 * How much of a limit is used.
 *
 * @internal
 */
final readonly class Quota
{
    public function __construct(public Limit $limit, public int $requests, public int $secondsLeft) {}

    public function isExceeded(): bool
    {
        return $this->requests > $this->limit->requests;
    }

    public function remaining(): int
    {
        return max(0, $this->limit->requests - $this->requests);
    }
}
