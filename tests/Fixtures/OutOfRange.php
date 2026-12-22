<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use PDOException;

/**
 * The error of PostgreSQL for a value out of the range of its column: SQLSTATE 22003, a string code as PDO gives.
 */
final class OutOfRange extends PDOException
{
    public function __construct()
    {
        parent::__construct('SQLSTATE[22003]: Numeric value out of range');
        $this->code = '22003';
    }
}
