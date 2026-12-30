<?php

declare(strict_types=1);

namespace Orbel\Lock;

use Closure;
use InvalidArgumentException;
use LogicException;
use Orbel\Clock\Duration;
use Orbel\Observability\Log;
use Throwable;

/** Avoids doing the same work twice. It protects no data: `Database::lock()` does. */
final class Lock
{
    private const int LONGEST_NAME = 100;

    /** A static call, because the locks keep nothing of a request. */
    private static ?LockStore $store = null;

    private static ?OpenTransactions $transactions = null;

    /** @internal */
    public static function start(LockStore $store, OpenTransactions $transactions): void
    {
        [self::$store, self::$transactions] = [$store, $transactions];
    }

    /**
     * Does the work, unless another program does it: the caller then has to try again later.
     *
     * @template T
     * @param string $duration longer than the work, such as `30 seconds`: the lock ends then, even after a crash
     * @param Closure(): T $work
     * @return T
     */
    public static function alone(string $name, string $duration, Closure $work): mixed
    {
        self::refuseWrongName($name);
        $seconds = Duration::inSeconds($duration)
            ?? throw new InvalidArgumentException("\"{$duration}\" is not a duration. Write '30 seconds' (R3).");
        $store = self::$store ?? throw new LogicException('No lock is taken before the start of the application.');
        self::$transactions?->refuse();
        $owner = bin2hex(random_bytes(16));
        $store->take($name, $owner, $seconds);

        try {
            return $work();
        } finally {
            self::release($store, $name, $owner);
        }
    }

    /** MySQL cuts a text that is not in UTF-8: two names would then share a lock. */
    private static function refuseWrongName(string $name): void
    {
        $size = mb_check_encoding($name, 'UTF-8') ? mb_strlen($name, 'UTF-8') : 0;

        if ($size === 0 || $size > self::LONGEST_NAME) {
            throw new InvalidArgumentException('The name of a lock has 1 to 100 characters, in UTF-8 (R3).');
        }
    }

    /** The work is done, and the lock ends by itself. */
    private static function release(LockStore $store, string $name, string $owner): void
    {
        try {
            $store->release($name, $owner);
        } catch (Throwable $error) {
            Log::exception($error);
        }
    }
}
