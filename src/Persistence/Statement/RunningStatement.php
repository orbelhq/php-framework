<?php

declare(strict_types=1);

namespace Orbel\Persistence\Statement;

/** @internal */
final readonly class RunningStatement
{
    /**
     * @param string $shown what the logs can say of it
     * @param int $start as `hrtime()` says it
     */
    public function __construct(public string $sql, public string $shown, public int $start) {}
}
