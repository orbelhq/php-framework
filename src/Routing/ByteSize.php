<?php

declare(strict_types=1);

namespace Orbel\Routing;

/**
 * A size that a project writes in words, such as `5 MB`.
 *
 * @internal
 */
final readonly class ByteSize
{
    private const array BYTES = ['KB' => 1 << 10, 'MB' => 1 << 20];

    /** @return ?int `null` when the text is not a size */
    public static function inBytes(string $text): ?int
    {
        if (preg_match('/\A([1-9]\d{0,4}) (KB|MB)\z/', $text, $part) !== 1) {
            return null;
        }

        return (int) $part[1] * self::BYTES[$part[2]];
    }
}
