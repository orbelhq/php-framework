<?php

declare(strict_types=1);

namespace Orbel\Observability;

use Closure;
use Throwable;

/**
 * The message never changes: the values go in the fields.
 *
 * @phpstan-type Fields array<string, bool|float|int|string>
 */
final class Log
{
    /** A static call, because a thread serves one request at a time. */
    private static ?Journal $journal = null;

    /** @param Fields $fields */
    public static function debug(string $event, string $message, array $fields = []): void
    {
        self::write(new Fact(Level::Debug, $event, $message, self::hide($fields)));
    }

    /** @param Fields $fields */
    public static function info(string $event, string $message, array $fields = []): void
    {
        self::write(new Fact(Level::Info, $event, $message, self::hide($fields)));
    }

    /** @param Fields $fields */
    public static function warn(string $event, string $message, array $fields = []): void
    {
        self::write(new Fact(Level::Warn, $event, $message, self::hide($fields)));
    }

    /** @param Fields $fields */
    public static function error(string $event, string $message, array $fields = []): void
    {
        self::write(new Fact(Level::Error, $event, $message, self::hide($fields)));
    }

    /**
     * @internal
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function hide(array $fields): array
    {
        return self::journal()->hidden->hide($fields);
    }

    /** @internal */
    public static function failure(Throwable $error): void
    {
        self::write(new Fact(Level::Error, 'failure', 'Something failed', Failure::fields($error)));
    }

    /** @internal */
    public static function write(Fact $fact): void
    {
        self::journal()->write($fact);
    }

    /** @internal */
    public static function start(Journal $journal): void
    {
        self::$journal = $journal;
    }

    /**
     * @internal
     * @template T
     * @param Fields $fields
     * @param Closure(): T $work
     * @return T
     */
    public static function during(array $fields, Closure $work): mixed
    {
        return self::journal()->during($fields, $work);
    }

    /** @internal */
    public static function stop(): void
    {
        self::journal()->close();
    }

    private static function journal(): Journal
    {
        return self::$journal ??= new Journal(Output::standard());
    }
}
