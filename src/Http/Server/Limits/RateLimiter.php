<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Limits;

use Orbel\Persistence\Transaction\Transaction;
use Orbel\Routing\Route;
use Orbel\Security\Authentication;
use Orbel\Security\Limits\Counters;
use Orbel\Security\Limits\DefaultLimit;
use Orbel\Security\Limits\Quota;
use Orbel\Security\Limits\SignInLimits;
use Orbel\Security\SignIn\AccountProtection;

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

    /** For an address that is not a route. */
    public function count(Authentication $known): Quota
    {
        return $this->default->count($known);
    }
}
