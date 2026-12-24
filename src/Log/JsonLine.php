<?php

declare(strict_types=1);

namespace Orbel\Log;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * A line of the log for a tool, one JSON object: `time` in UTC, `level`, `message`, the `request_id` and the `trace_id`
 * of a request, then the whole `context`. A character beyond ASCII is escaped, so none breaks the line or hides.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class JsonLine
{
    private const array IDS = ['request_id' => true, 'trace_id' => true];

    /** Bytes that are not UTF-8 are replaced: they never cost the value that holds them. */
    private const int FLAGS = JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;

    /**
     * @param array<mixed> $context
     */
    public static function of(string $level, string $message, array $context): string
    {
        $time = new DateTimeImmutable('now', new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
        $line = ['time' => $time, 'level' => $level, 'message' => Placeholders::fill($message, $context)];

        return self::encoded($line + array_intersect_key($context, self::IDS) + [
            'context' => (object) array_map(self::loggable(...), array_diff_key($context, self::IDS)),
        ]);
    }

    /**
     * @param array<mixed> $values
     */
    public static function encoded(array $values, int $flags = 0): string
    {
        return (string) json_encode(array_map(self::loggable(...), $values), self::FLAGS | $flags);
    }

    private static function loggable(mixed $value): mixed
    {
        return $value instanceof Throwable ? ThrowableContext::of($value) : $value;
    }
}
