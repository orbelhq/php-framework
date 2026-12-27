<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use Throwable;

/**
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Transaction
{
    /**
     * Runs the work in a transaction of the driver: committed when it returns, rolled back when it throws.
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     */
    public static function run(Driver $driver, Closure $work): mixed
    {
        $driver->begin();

        try {
            $result = $work();
            $driver->commit();

            return $result;
        } catch (Throwable $error) {
            if ($driver->inTransaction()) {
                $driver->rollBack();
            }

            throw $error;
        }
    }
}
