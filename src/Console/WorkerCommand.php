<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use Orbel\Jobs\Worker;
use Override;

/** @internal */
final readonly class WorkerCommand implements Command
{
    public function __construct(private Worker $worker) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        $this->worker->run();
    }
}
