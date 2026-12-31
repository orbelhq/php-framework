<?php

declare(strict_types=1);

namespace Orbel\Observability;

use Closure;
use Orbel\Observability\Export\FailureReport;
use Orbel\Observability\Logging\ExceptionFields;
use Orbel\Observability\Logging\FatalErrorFields;
use Orbel\Observability\Logging\Level;
use Orbel\Observability\Logging\Logger;
use Orbel\Observability\Logging\LogRecord;
use Orbel\Observability\Logging\Output;
use Throwable;

/**
 * The message never changes: the values go in the fields.
 *
 * @phpstan-type Fields array<string, bool|float|int|string>
 */
final class Log
{
    /** A static call, because a thread serves one request at a time. */
    private static ?Logger $logger = null;

    /** @param Fields $fields */
    public static function debug(string $event, string $message, array $fields = []): void
    {
        self::write(new LogRecord(Level::Debug, $event, $message, self::hide($fields)));
    }

    /** @param Fields $fields */
    public static function info(string $event, string $message, array $fields = []): void
    {
        self::write(new LogRecord(Level::Info, $event, $message, self::hide($fields)));
    }

    /** @param Fields $fields */
    public static function warn(string $event, string $message, array $fields = []): void
    {
        self::write(new LogRecord(Level::Warn, $event, $message, self::hide($fields)));
    }

    /** @param Fields $fields */
    public static function error(string $event, string $message, array $fields = []): void
    {
        self::write(new LogRecord(Level::Error, $event, $message, self::hide($fields)));
    }

    /**
     * @internal
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function hide(array $fields): array
    {
        return self::logger()->hidden->hide($fields);
    }

    /** @internal */
    public static function exception(Throwable $error): void
    {
        self::write(LogRecord::failure(ExceptionFields::of($error)));
        self::logger()->report(FailureReport::of($error));
    }

    /**
     * @internal
     * @param ?array{type: int, message: string, file: string, line: int, ...} $last what `error_get_last` gives
     */
    public static function fatalError(?array $last): void
    {
        self::write(LogRecord::failure(FatalErrorFields::of($last)));
        self::logger()->report(FailureReport::ofAFatalError($last));
    }

    /** @internal */
    public static function write(LogRecord $record): void
    {
        self::logger()->write($record);
    }

    /** @internal */
    public static function start(Logger $logger): void
    {
        self::$logger = $logger;
    }

    /**
     * @internal
     * @template T
     * @param Fields $fields
     * @param Closure(): T $work
     * @return T
     */
    public static function withContext(array $fields, Closure $work): mixed
    {
        return self::logger()->withContext($fields, $work);
    }

    /** @internal */
    public static function traceparent(): string
    {
        return self::logger()->traceparent();
    }

    /** @internal */
    public static function stop(): void
    {
        self::logger()->close();
    }

    private static function logger(): Logger
    {
        return self::$logger ??= new Logger(Output::standard());
    }
}
