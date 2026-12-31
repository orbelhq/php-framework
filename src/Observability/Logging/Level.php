<?php

declare(strict_types=1);

namespace Orbel\Observability\Logging;

use InvalidArgumentException;

/** @internal */
enum Level: string
{
    case Debug = 'debug';
    case Info = 'info';
    case Warn = 'warn';
    case Error = 'error';

    public static function lowest(string $setting): self
    {
        return match ($setting) {
            'debug' => self::Debug,
            'info' => self::Info,
            'warn', 'error' => self::Warn,
            default => throw new InvalidArgumentException(
                "LOG_LEVEL is debug, info, warn or error, not \"{$setting}\".",
            ),
        };
    }

    public function reaches(self $lowest): bool
    {
        return $this->severity() >= $lowest->severity();
    }

    /** The numbers of OpenTelemetry. */
    private function severity(): int
    {
        return match ($this) {
            self::Debug => 5,
            self::Info => 9,
            self::Warn => 13,
            self::Error => 17,
        };
    }
}
