<?php

declare(strict_types=1);

namespace Orbel\Log;

use Deprecated;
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
 * characters are escaped, so that a value never writes a line of its own. An exception of the context, such as
 * `['exception' => $error]`, gives its class, message, place, causes and calls, without the arguments of the calls.
 * A line written during a request ends with its `request_id`, the `X-Request-Id` of the response, and the `trace_id` of
 * its `traceparent`: {@see RequestLogger} gives them to any logger.
 * Messages below `LOG_LEVEL` (`debug` by default) are left out. A line that cannot be written goes to the log of
 * PHP (`error_log`) instead: logging never stops a request.
 */
final class Logger extends AbstractLogger
{
    private const array LEVELS = [
        'debug' => 0, 'info' => 1, 'notice' => 2, 'warning' => 3,
        'error' => 4, 'critical' => 5, 'alert' => 6, 'emergency' => 7,
    ];

    /** The control characters, and the marks of Unicode that break a line, change the order of the text or hide. */
    private const string CONTROLS
        = '/[\p{Cc}\x{061C}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u';

    /** In a message that is not UTF-8, any byte beyond ASCII can be a control character of an 8-bit terminal. */
    private const string BYTES = '/[\x00-\x1f\x7f-\xff]/';

    /** Bytes that are not UTF-8 are replaced: they never cost the value that holds them. */
    private const int JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;

    /** The control characters that have a short escape. */
    private const array ESCAPES = ["\n" => '\n', "\r" => '\r', "\t" => '\t'];

    private readonly int $minimum;

    /** @var array<string, string> the `request_id` of the current request, and its `trace_id` */
    private array $request = [];

    public function __construct(string $level = 'debug', private readonly string $file = 'php://stderr')
    {
        $this->minimum = self::rank($level);
    }

    /**
     * Gives the lines that follow the ids of a request, or none.
     *
     * @param array<string, string> $ids
     */
    #[Deprecated('removed in 4.0: Orbel gives its ids to the lines of any PSR-3 logger', '3.3')]
    public function request(array $ids): void
    {
        $this->request = $ids;
    }

    /**
     * @param array<mixed> $context
     */
    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $name = is_string($level) ? $level : '';

        if (self::rank($name) >= $this->minimum) {
            $text = self::escape(self::interpolate($message, $context, $this->request));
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
     * Replaces each `{name}` once, in one pass: a value that holds a placeholder is written as it is. No placeholder
     * takes the id of the request, and no value of the context replaces it.
     *
     * @param array<mixed> $context
     * @param array<string, string> $request
     */
    private static function interpolate(string|Stringable $message, array $context, array $request): string
    {
        $text = (string) $message;
        $fits = static fn(mixed $value, int|string $key): bool => self::fits($text, $key, $value);
        $placed = array_filter($context, $fits, ARRAY_FILTER_USE_BOTH);
        $placeholders = array_map(static fn(int|string $key): string => '{' . $key . '}', array_keys($placed));

        $rest = array_diff_key($context, array_filter($placed, self::isPlain(...)), $request);

        return strtr($text, array_combine($placeholders, array_map(self::text(...), $placed)))
            . self::rest($rest + $request);
    }

    /**
     * Whether a placeholder says all about the value: an exception still has its place, its causes and its calls.
     */
    private static function isPlain(mixed $value): bool
    {
        return !$value instanceof Throwable;
    }

    private static function fits(string $message, int|string $key, mixed $value): bool
    {
        return str_contains($message, '{' . $key . '}') && (is_scalar($value) || $value instanceof Stringable);
    }

    private static function text(mixed $value): string
    {
        return $value instanceof Throwable ? ThrowableContext::summary($value) : self::string($value);
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) || $value instanceof Stringable ? (string) $value : '';
    }

    /**
     * @param array<mixed> $rest the context values that no placeholder took, and the exceptions
     *
     * @return string the values as JSON after a space, or nothing
     */
    private static function rest(array $rest): string
    {
        $json = json_encode(array_map(self::loggable(...), $rest), self::JSON);

        return $rest === [] || $json === false ? '' : ' ' . $json;
    }

    private static function loggable(mixed $value): mixed
    {
        return $value instanceof Throwable ? ThrowableContext::of($value) : $value;
    }

    /**
     * Writes the control characters of a message as escapes (`\n`, `\x1b`...): a value cannot start a forged line.
     */
    private static function escape(string $message): string
    {
        $unsafe = preg_match('//u', $message) === 1 ? self::CONTROLS : self::BYTES;

        return (string) preg_replace_callback($unsafe, self::escaped(...), $message);
    }

    /**
     * @param array<int|string, string> $match
     */
    private static function escaped(array $match): string
    {
        return self::ESCAPES[$match[0]] ?? '\x' . implode('\x', str_split(bin2hex($match[0]), 2));
    }

    /**
     * The name of a level that a setting gives, in lower case.
     *
     * @throws InvalidArgumentException when there is no such level
     *
     * @internal
     */
    public static function level(string $name): string
    {
        return array_keys(self::LEVELS)[self::rank($name)];
    }

    private static function rank(string $level): int
    {
        $levels = implode(', ', array_keys(self::LEVELS));

        return self::LEVELS[strtolower($level)]
            ?? throw new InvalidArgumentException(sprintf('Unknown log level "%s": use %s.', $level, $levels));
    }
}
