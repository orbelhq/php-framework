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
 * `LOG_FORMAT=json` writes each line as one JSON object instead, {@see LogFormat}.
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

    /** @var array<string, string> the `request_id` of the current request, and its `trace_id` */
    private array $request = [];

    /**
     * @param string $level the lowest one written
     */
    public function __construct(
        string $level = 'debug',
        private readonly string $file = 'php://stderr',
        private readonly LogFormat $format = LogFormat::Text,
    ) {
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
            $text = Placeholders::without((string) $message, $this->request);
            $context = array_diff_key($context, $this->request) + $this->request;
            $this->write($this->format->line(strtolower($name), $text, $context));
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
