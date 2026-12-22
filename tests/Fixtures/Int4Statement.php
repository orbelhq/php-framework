<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use PDOStatement;

/**
 * A statement that answers SQLSTATE 22003 to an integer parameter beyond 32 bits, as PostgreSQL does.
 */
final class Int4Statement extends PDOStatement
{
    /**
     * @param array<mixed>|null $params
     */
    #[Override]
    public function execute(?array $params = null): bool
    {
        return array_any($params ?? [], self::isTooLarge(...)) ? throw new SqlError('22003') : parent::execute($params);
    }

    private static function isTooLarge(mixed $value): bool
    {
        return is_int($value) && ($value > 2_147_483_647 || $value < -2_147_483_648);
    }
}
