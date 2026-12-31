<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use Throwable;

/** @internal */
final readonly class JobResult
{
    /** @param ?Throwable $error none when the job is done */
    public function __construct(public string $job, public ?Throwable $error) {}
}
