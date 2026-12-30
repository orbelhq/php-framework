<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Persistence\Transaction;
use Orbel\Routing\Route;
use Orbel\Security\AccountProtection;
use Orbel\Security\Counters;
use Orbel\Security\DefaultLimit;
use Orbel\Security\SignInLimits;

/** @internal */
final readonly class RateLimiter
{
    private DefaultLimit $default;

    private SignInLimits $signIns;

    private AccountProtection $accounts;

    public function __construct(
        private Counters $counters,
        Transaction $transaction,
        int $requestsPerMinute,
        int $signInsPerIp,
    ) {
        $this->default = new DefaultLimit($requestsPerMinute, $counters->default);
        $this->signIns = new SignInLimits($signInsPerIp);
        $this->accounts = new AccountProtection($transaction);
    }

    public function forRequest(Route $route): RequestLimits
    {
        $signIns = $route->signInField === null ? [] : $this->signIns->of($route->signInField);

        return new RequestLimits($route, $signIns, $this->default, $this->counters->routes, $this->accounts);
    }
}
