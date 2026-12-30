<?php

declare(strict_types=1);

namespace Orbel\Clock;

/**
 * A time that a project writes in words, such as `15 minutes`.
 *
 * @internal
 */
final readonly class Duration
{
    private const array SECONDS = ['second' => 1, 'minute' => 60, 'hour' => 3_600, 'day' => 86_400];

    /** @return ?int `null` when the text is not a duration */
    public static function inSeconds(string $text): ?int
    {
        if (preg_match('/\A([1-9]\d{0,3}) (second|minute|hour|day)s?\z/', $text, $part) !== 1) {
            return null;
        }

        return (int) $part[1] * self::SECONDS[$part[2]];
    }
}
