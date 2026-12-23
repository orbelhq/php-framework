<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use ErrorException;
use Orbel\Log\Logger;
use Psr\Log\LoggerInterface;

/**
 * The PHP errors of the routes of a request or of a command: a warning or a notice is an `ErrorException`, which
 * the API answers as a `500` problem with the id of the request and a command as its error; a deprecation is logged,
 * so that a new version of PHP or of a package never stops the API. An error that `error_reporting()` leaves out
 * stays silent.
 *
 * A fatal error, such as the memory or the time limit, ends PHP itself: it is logged, then answered when nothing
 * of a response has left.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class PhpErrors
{
    private const array DEPRECATIONS = [E_DEPRECATED, E_USER_DEPRECATED];

    private const array FATAL = [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_USER_ERROR, E_RECOVERABLE_ERROR];

    /**
     * @param Closure(): ?LoggerInterface $log the logger, made only when an error comes; none drops a deprecation
     */
    public function __construct(private Closure $log) {}

    /**
     * The errors of a command: a deprecation goes to the standard error.
     */
    public static function ofCommands(): self
    {
        return new self(static fn(): LoggerInterface => new Logger());
    }

    /**
     * Runs the work with this handler of the errors, then puts the previous one back, also when the work left one
     * of its own; an `exit()` of the work, which runs no `finally`, leaves it in place.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function during(Closure $work): mixed
    {
        $handler = $this->handle(...);
        set_error_handler($handler);

        try {
            return $work();
        } finally {
            self::restore($handler);
        }
    }

    /**
     * Takes the handlers off down to this one: PHP gives the handler on top only when another one replaces it.
     */
    private static function restore(Closure $handler): void
    {
        do {
            $top = set_error_handler(null);
            restore_error_handler();
            restore_error_handler();
        } while ($top !== $handler && $top !== null);
    }

    /**
     * Never shows an error in a response: the log has them all. The result of `ini_set()` is not read: a value that
     * the server locked, with `php_admin_flag`, stays.
     */
    public static function hidden(): void
    {
        ini_set('display_errors', '0');
    }

    /**
     * When PHP stops on a fatal error, logs it and runs the answer.
     *
     * @param Closure(): void $answer
     */
    public function onFatal(Closure $answer): void
    {
        register_shutdown_function(fn() => $this->stopped(error_get_last(), $answer));
    }

    /**
     * @param ?array{type: int, message: string, file: string, line: int} $error the last error of PHP
     * @param Closure(): void $answer
     */
    public function stopped(?array $error, Closure $answer): void
    {
        if ($error === null || !in_array($error['type'], self::FATAL, true)) {
            return;
        }

        $context = ['message' => $error['message'], 'file' => $error['file'], 'line' => $error['line']];
        ($this->log)()?->critical('PHP stopped: {message} in {file}:{line}', $context);
        $answer();
    }

    /**
     * @param string|int ...$place the file and the line, as PHP gives them
     *
     * @throws ErrorException for a warning or a notice
     */
    private function handle(int $level, string $message, string|int ...$place): bool
    {
        [$file, $line] = [(string) $place[0], (int) $place[1]];

        if ((error_reporting() & $level) === 0) {
            return false;
        }

        if (in_array($level, self::DEPRECATIONS, true)) {
            $context = ['message' => $message, 'file' => $file, 'line' => $line];
            ($this->log)()?->notice('Deprecated: {message} in {file}:{line}', $context);

            return true;
        }

        throw new ErrorException($message, 0, $level, $file, $line);
    }
}
