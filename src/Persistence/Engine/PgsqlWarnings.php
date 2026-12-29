<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Closure;

/**
 * The extension only warns when a connection fails, and the sentence of its warning is nowhere else.
 *
 * @internal
 */
final class PgsqlWarnings
{
    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public static function refuse(Closure $work): mixed
    {
        set_error_handler(static fn(int $level, string $warning): never => throw new SqlError(
            SqlError::CONNECTION_FAILURE,
            $warning,
        ));

        try {
            return $work();
        } finally {
            restore_error_handler();
        }
    }
}
