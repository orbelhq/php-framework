<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use Closure;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Override;

/** Something else happens just after each answer. */
final readonly class InterruptedSource implements Source
{
    /** @param Closure(): void $after */
    public function __construct(private Source $inside, private Closure $after) {}

    #[Override]
    public function rows(Statement $statement): array
    {
        $rows = $this->inside->rows($statement);
        ($this->after)();

        return $rows;
    }
}
