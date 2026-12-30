<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Persistence\Transaction;
use Orbel\Routing\Route;
use Orbel\Security\Counter;
use Orbel\Security\DefaultLimit;
use Orbel\Security\MemoryCounter;
use Orbel\Security\Servers;
use Orbel\Security\SqlCounter;

/** @internal */
final readonly class RateLimiter
{
    /** @param Counter $counter the one that all the servers share */
    private function __construct(private DefaultLimit $default, private Counter $counter) {}

    public static function inDatabase(Transaction $transaction, int $requestsPerMinute): self
    {
        $default = new DefaultLimit($requestsPerMinute, new Servers($transaction), new MemoryCounter());

        return new self($default, new SqlCounter($transaction));
    }

    public function forRequest(Route $route): RequestLimits
    {
        return new RequestLimits($route, $this->default, $this->counter);
    }
}
