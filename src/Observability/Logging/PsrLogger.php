<?php

declare(strict_types=1);

namespace Orbel\Observability\Logging;

use Orbel\Observability\Log;
use Override;
use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;
use Stringable;
use Throwable;

/** @internal */
final class PsrLogger extends AbstractLogger
{
    private const string EVENT = 'library.message';

    /** @param array<mixed> $context */
    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $ours = match ($level) {
            LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL, LogLevel::ERROR => Level::Error,
            LogLevel::WARNING => Level::Warn,
            LogLevel::NOTICE, LogLevel::INFO => Level::Info,
            LogLevel::DEBUG => Level::Debug,
            default => throw new InvalidArgumentException('PSR-3 has no such level.'),
        };

        Log::write(new LogRecord($ours, self::EVENT, (string) $message, self::fields($context)));
    }

    /**
     * @param array<mixed> $context
     * @return array<string, mixed>
     */
    private static function fields(array $context): array
    {
        $exception = $context['exception'] ?? null;
        $failure = $exception instanceof Throwable ? ExceptionFields::of($exception) : [];
        $fields = [];

        foreach (array_diff_key($context, $failure === [] ? [] : ['exception' => true]) as $name => $value) {
            $fields[is_int($name) ? "context.{$name}" : $name] = $value;
        }

        return $failure + Log::hide($fields);
    }
}
