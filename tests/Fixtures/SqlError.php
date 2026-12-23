<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use PDOException;

/**
 * An error of a database server with its SQLSTATE, a string code as PDO gives, such as 22003 for a value out of the
 * range of its column.
 */
final class SqlError extends PDOException
{
    public function __construct(string $sqlState)
    {
        parent::__construct(sprintf('SQLSTATE[%s]: Refused by the server', $sqlState));
        $this->code = $sqlState;
        $this->errorInfo = [$sqlState, null, 'Refused by the server'];
    }
}
