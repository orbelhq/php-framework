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
        $level = is_string($level) ? $level : '';

        if (self::rank($level) < $this->minimum) {
            return;
        }

        $message = self::escape(self::interpolate($message, $context));
        $line = sprintf('%s %s %s', gmdate('Y-m-d H:i:s'), strtoupper($level), $message);

        try {
            Files::append($this->file, $line . "\n");
        } catch (FilesystemException $error) {
            // The last channel left: the log of PHP, with why the line could not be written where it should.
            error_log($error->getMessage() . ': ' . $line);
        }
    }

    /**
     * @param array<mixed> $context
     */
    private static function interpolate(string|Stringable $message, array $context): string
    {
        $message = (string) $message;
        $rest = [];

        foreach ($context as $key => $value) {
            $value = $value instanceof Throwable ? $value::class . ': ' . $value->getMessage() : $value;
            $placeholder = '{' . $key . '}';

            if (str_contains($message, $placeholder) && (is_scalar($value) || $value instanceof Stringable)) {
                $message = str_replace($placeholder, (string) $value, $message);
            } else {
                $rest[$key] = $value;
            }
        }

        $json = json_encode($rest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $rest === [] || $json === false ? $message : $message . ' ' . $json;
    }

    /**
     * Writes the control characters of a message as escapes (`\n`, `\x1b`...): a value cannot start a forged line.
     */
    private static function escape(string $message): string
    {
        return (string) preg_replace_callback(
            '/[\x00-\x1f\x7f]/',
            static fn(array $match): string => match ($match[0]) {
                "\n" => '\n',
                "\r" => '\r',
                "\t" => '\t',
                default => sprintf('\x%02x', ord($match[0])),
            },
            $message,
        );
    }

    private static function rank(string $level): int
    {
        $levels = implode(', ', array_keys(self::LEVELS));

        return self::LEVELS[strtolower($level)]
            ?? throw new InvalidArgumentException(sprintf('Unknown log level "%s": use %s.', $level, $levels));
    }
}
