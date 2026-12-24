<?php

declare(strict_types=1);

namespace Orbel\Log;

use Psr\Log\InvalidArgumentException;

/**
 * How {@see Logger} writes a line, `LOG_FORMAT`: `text` for a person, or `json` for a tool that collects the logs.
 */
enum LogFormat: string
{
    /** `2026-12-19 21:00:01 INFO User 3 created {"email":"ada@example.com","request_id":"9f2c1ab3e4d5f607"}` */
    case Text = 'text';

    /** `{"time":"2026-12-19T21:00:01.042Z","level":"info","message":"User 3 created",...}` */
    case Json = 'json';

    /**
     * @throws InvalidArgumentException when there is no such format
     *
     * @internal
     */
    public static function named(string $name): self
    {
        return self::tryFrom(strtolower($name))
            ?? throw new InvalidArgumentException(sprintf('Unknown log format "%s": use text, json.', $name));
    }

    /**
     * The line of a message, without its end.
     *
     * @param array<mixed> $context
     *
     * @internal
     */
    public function line(string $level, string $message, array $context): string
    {
        return $this === self::Json
            ? JsonLine::of($level, $message, $context)
            : TextLine::of($level, $message, $context);
    }
}
