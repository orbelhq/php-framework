<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Override;

final class CountedSource implements Source
{
    public private(set) int $statements = 0;

    public function __construct(private readonly Source $inside) {}

    #[Override]
    public function rows(Statement $statement): array
    {
        ++$this->statements;

        return $this->inside->rows($statement);
    }
}
