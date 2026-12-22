<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDOStatement;

/**
 * A statement whose INSERT the server refuses with one SQLSTATE.
 */
final class RefusingStatement extends PDOStatement
{
    protected function __construct(private readonly string $sqlState) {}

    /**
     * @param array<mixed>|null $params
     */
    #[Override]
    public function execute(?array $params = null): bool
    {
        return str_starts_with($this->queryString, 'INSERT')
            ? throw new SqlError($this->sqlState)
            : parent::execute($params);
    }
}
