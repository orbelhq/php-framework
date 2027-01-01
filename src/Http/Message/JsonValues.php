<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use JsonException;

/**
 * Tiny values take much more memory than their text: 1 MB can become 60 MB (M3).
 *
 * @internal
 */
final class JsonValues
{
    private const int USUAL = 50_000;

    private const int USUAL_BYTES = 1 << 20;

    /**
     * @param positive-int $depth how many levels are read
     * @throws Problem above 50,000 values for each MB that the route accepts
     * @throws JsonException when such a body is not JSON, or too deep to be read (H6)
     */
    public static function refuseTooMany(int $maxBytes, string $json, int $depth): void
    {
        if (self::areMoreThan(self::mostIn($maxBytes), $json)) {
            throw json_validate($json, $depth) ? Problem::tooLarge() : new JsonException('Not JSON.');
        }
    }

    /** @return int how many values a body of this size can hold */
    public static function mostIn(int $maxBytes): int
    {
        return max(self::USUAL, intdiv($maxBytes * self::USUAL, self::USUAL_BYTES));
    }

    public static function areMoreThan(int $most, string $json): bool
    {
        // Almost every body stops here: a sign inside of a text only matters in the others.
        return self::count($json) > $most && self::count(self::withoutTexts($json)) > $most;
    }

    /** An empty object or list counts twice: it takes as much memory as one that holds a value. */
    private static function count(string $json): int
    {
        return 1 + substr_count($json, '{') + substr_count($json, '[') + substr_count($json, ',');
    }

    /** The escapes leave first: no quote is then read twice, even in a text that never ends. */
    private static function withoutTexts(string $json): string
    {
        $plain = str_replace(['\\\\', '\\"'], '', $json);

        return preg_replace('/"[^"]*+"?/', '', $plain) ?? $json;
    }
}
