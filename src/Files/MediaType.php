<?php

declare(strict_types=1);

namespace Orbel\Files;

/** @internal */
final class MediaType
{
    /** The names of RFC 6838, in small letters and without parameters. */
    private const string FORM = '#\A[a-z0-9][a-z0-9!\#$&^_.+-]{0,48}/[a-z0-9][a-z0-9!\#$&^_.+-]{0,48}\z#';

    public static function isWellWritten(string $type): bool
    {
        return preg_match(self::FORM, $type) === 1;
    }

    /**
     * A format has several names, such as `text/xml` and `application/xml`, or `audio/wav` and `audio/x-wav`.
     *
     * @param string $found what the first bytes say
     */
    public static function isSameFormat(string $announced, string $found): bool
    {
        return self::format($announced) === self::format($found) || self::isPlainText($announced, $found);
    }

    private static function format(string $type): string
    {
        return (string) preg_replace('#\A[^/]*/(?:x-)?#', '', $type);
    }

    /** The first bytes do not tell a letter from a CSV or from code, but they tell what a browser would run. */
    private static function isPlainText(string $announced, string $found): bool
    {
        return str_starts_with($announced, 'text/')
            && (str_starts_with($found, 'text/') || $found === 'application/json')
            && !in_array($found, ['text/html', 'text/xml'], true);
    }
}
