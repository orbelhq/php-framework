<?php

declare(strict_types=1);

namespace Orbel\Application;

use Closure;

/** One short transaction, for an action that calls a service: call it first, then store what it said. */
interface UnitOfWork
{
    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function run(Closure $work): mixed;
}
