<?php

declare(strict_types=1);

namespace Orbel\Persistence\Transaction;

use Closure;
use Orbel\Application\UnitOfWork;
use Override;

/** @internal */
final readonly class SqlUnitOfWork implements UnitOfWork
{
    public function __construct(private Transaction $transaction) {}

    #[Override]
    public function run(Closure $work): mixed
    {
        return $this->transaction->run($work);
    }
}
