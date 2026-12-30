<?php

declare(strict_types=1);

namespace Orbel\Security;

use Orbel\Application\Caller;

/** @internal */
final readonly class DefaultLimit
{
    public function __construct(private int $requestsPerMinute, private Servers $servers, private Counter $counter) {}

    public function count(Caller $caller): Quota
    {
        $limit = Limit::perMinute($this->servers->shareOf($this->requestsPerMinute));

        return $this->counter->count($limit, PartitionKey::caller($caller), $caller->now);
    }
}
