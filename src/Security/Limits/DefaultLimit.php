<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use Orbel\Security\Authentication;

/** @internal */
final readonly class DefaultLimit
{
    public function __construct(private int $requestsPerMinute, private Counter $counter) {}

    public function count(Authentication $known): Quota
    {
        $limit = Limit::perMinute($this->requestsPerMinute);

        return $this->counter->count($limit, $known->partition(), $known->caller->now);
    }
}
