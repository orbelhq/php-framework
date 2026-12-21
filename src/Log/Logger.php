<?php

declare(strict_types=1);

namespace Orbel\Log;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Override;
use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException;
use Stringable;
use Throwable;

/**
 * A PSR-3 logger that writes one readable line per message, to the standard error by default, where
 * `orbel serve` and `orbel logs` show it:
 *
 * `2026-12-19 21:00:01 INFO User 3 created {"email":"ada@example.com"}`
 *
 * A controller or a service asks for it by type, `LoggerInterface $logger`, then calls `$logger->info(...)`.
 * `{name}` in the message is replaced by the context value of that name; the other values follow as JSON. Control
 * characters are escaped, so that a value never writes a line of its own.
 * Messages below `LOG_LEVEL` (`debug` by default) are left out. A line that cannot be written goes to the log of
 * PHP (`error_log`) instead: logging never stops a request.
 */
final class Logger extends AbstractLogger
{
    private const array LEVELS = [
        'debug' => 0, 'info' => 1, 'notice' => 2, 'warning' => 3,
        'error' => 4, 'critical' => 5, 'alert' => 6, 'emergency' => 7,
    ];

    /** The control characters that have a short escape. */
    private const array ESCAPES = ["\n" => '\n', "\r" => '\r', "\t" => '\t'];

    private readonly int $minimum;

    public function __construct(string $level = 'debug', private readonly string $file = 'php://stderr')
    {
        $this->minimum = self::rank($level);
    }

    /**
     * @param array<mixed> $context
     */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $name = is_string($level) ? $level : '';

        if (self::rank($name) >= $this->minimum) {
            $text = self::escape(self::interpolate($message, $context));
            $this->write(sprintf('%s %s %s', gmdate('Y-m-d H:i:s'), strtoupper($name), $text));
        }
    }

    private function write(string $line): void
    {
        try {
            Files::append($this->file, $line . "\n");
        } catch (FilesystemException $error) {
            // The last channel left: the log of PHP, with why the line could not be written where it should.
            error_log($error->getMessage() . ': ' . $line);
        }
    }

    /**
     * Replaces each `{name}` once, in one pass: a value that holds a placeholder is written as it is.
     *
     * @param array<mixed> $context
     */
    private static function interpolate(string|Stringable $message, array $context): string
    {
        $text = (string) $message;
        $values = array_map(self::loggable(...), $context);
        $fits = static fn(mixed $value, int|string $key): bool => self::fits($text, $key, $value);
        $placed = array_filter($values, $fits, ARRAY_FILTER_USE_BOTH);
        $placeholders = array_map(static fn(int|string $key): string => '{' . $key . '}', array_keys($placed));

        return strtr($text, array_combine($placeholders, array_map(self::text(...), $placed)))
            . self::rest(array_diff_key($values, $placed));
    }

    /**
     * An exception logs as its class and its message.
     */
    private static function loggable(mixed $value): mixed
    {
        return $value instanceof Throwable ? $value::class . ': ' . $value->getMessage() : $value;
    }

    private static function fits(string $message, int|string $key, mixed $value): bool
    {
        return str_contains($message, '{' . $key . '}') && (is_scalar($value) || $value instanceof Stringable);
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) || $value instanceof Stringable ? (string) $value : '';
    }

    /**
     * @param array<mixed> $rest the context values that no placeholder took
     *
     * @return string the values as JSON after a space, or nothing
     */
    private static function rest(array $rest): string
    {
        $json = json_encode($rest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $rest === [] || $json === false ? '' : ' ' . $json;
    }

    /**
     * Writes the control characters of a message as escapes (`\n`, `\x1b`...): a value cannot start a forged line.
     */
    private static function escape(string $message): string
    {
        return (string) preg_replace_callback('/[\x00-\x1f\x7f]/', self::escaped(...), $message);
    }

    /**
     * @param array<int|string, string> $match
     */
    private static function escaped(array $match): string
    {
        return self::ESCAPES[$match[0]] ?? sprintf('\x%02x', ord($match[0]));
    }

    private static function rank(string $level): int
    {
        $levels = implode(', ', array_keys(self::LEVELS));

        return self::LEVELS[strtolower($level)]
            ?? throw new InvalidArgumentException(sprintf('Unknown log level "%s": use %s.', $level, $levels));
    }
}
