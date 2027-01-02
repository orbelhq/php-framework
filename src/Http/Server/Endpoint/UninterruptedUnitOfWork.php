<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Closure;
use Orbel\Application\UnitOfWork;
use Override;

/** @internal */
final readonly class UninterruptedUnitOfWork implements UnitOfWork
{
    public function __construct(private UnitOfWork $unitOfWork, private RouteTime $time) {}

    #[Override]
    public function run(Closure $work): mixed
    {
        return $this->time->duringWrite(fn(): mixed => $this->unitOfWork->run($work));
    }
}
