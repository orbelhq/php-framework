<?php

declare(strict_types=1);

namespace Orbel\Package;

use Closure;
use Orbel\Persistence\Transaction;
use Orbel\Security\Sessions;

/**
 * What the core lends to a package.
 *
 * @internal
 */
final readonly class Services
{
    /** @param Closure(class-string): Sessions $sessions */
    public function __construct(public Transaction $transaction, private Closure $sessions) {}

    /** @param class-string $action the one that receives them: its name says how somebody signs in */
    public function sessionsFor(string $action): Sessions
    {
        return ($this->sessions)($action);
    }
}
