<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDO;
use PDOStatement;

/**
 * SQLite in memory that keeps the SQL of each statement it prepares, to count the queries of a call.
 */
final class QueryLog extends PDO
{
    /**
     * @var list<string>
     */
    public private(set) array $queries = [];

    public function __construct()
    {
        parent::__construct('sqlite::memory:');
    }

    /**
     * @param array<mixed> $options
     */
    #[Override]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;

        return parent::prepare($query, $options);
    }
}
