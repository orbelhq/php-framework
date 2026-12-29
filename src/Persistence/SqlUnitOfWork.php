<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Closure;
use Orbel\Action\UnitOfWork;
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
