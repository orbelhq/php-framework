<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Persistence\Transaction;
use Orbel\Routing\Route;
use Orbel\Security\AccountProtection;
use Orbel\Security\Counter;
use Orbel\Security\DefaultLimit;
use Orbel\Security\MemoryCounter;
use Orbel\Security\Servers;
use Orbel\Security\SignInLimits;
use Orbel\Security\SqlCounter;

/** @internal */
final readonly class RateLimiter
{
    /** @param Counter $counter the one that all the servers share */
    private function __construct(
        private DefaultLimit $default,
        private Counter $counter,
        private SignInLimits $signIns,
        private AccountProtection $accounts,
    ) {}

    public static function inDatabase(Transaction $transaction, int $requestsPerMinute, int $signInsPerIp): self
    {
        return new self(
            new DefaultLimit($requestsPerMinute, new Servers($transaction), new MemoryCounter()),
            new SqlCounter($transaction),
            new SignInLimits($signInsPerIp),
            new AccountProtection($transaction),
        );
    }

    public function forRequest(Route $route): RequestLimits
    {
        $signIns = $route->signInField === null ? [] : $this->signIns->of($route->signInField);

        return new RequestLimits($route, $signIns, $this->default, $this->counter, $this->accounts);
    }
}
