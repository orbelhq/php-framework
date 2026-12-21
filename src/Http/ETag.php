<?php

declare(strict_types=1);

namespace Orbel\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * Entity tags (RFC 9110 §8.8.3): the strong tag of a response and the `If-None-Match` and `If-Match` comparisons.
 * A gzip body is another representation, so its tag ends with `-gzip`; both tags match the same state.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ETag
{
    private const string GZIP = '-gzip';

    /**
     * The `ETag` the response already has, or a strong tag of its body: the first 128 bits of its SHA-256, in
     * base64url, so that it changes with every change of the JSON.
     */
    public static function of(ResponseInterface $response): string
    {
        $tag = $response->getHeaderLine('ETag');

        if ($tag !== '') {
            return $tag;
        }

        $digest = substr(hash('sha256', (string) $response->getBody(), true), 0, 16);

        return '"' . rtrim(strtr(base64_encode($digest), '+/', '-_'), '=') . '"';
    }

    /**
     * The tag of the gzip representation: `"abc"` becomes `"abc-gzip"`.
     */
    public static function gzip(string $tag): string
    {
        return str_ends_with($tag, '"') ? substr($tag, 0, -1) . self::GZIP . '"' : $tag;
    }

    /**
     * Whether an `If-None-Match` header matches the tag, by weak comparison: `W/` is ignored.
     */
    public static function noneMatch(string $header, string $tag): bool
    {
        return self::matches($header, $tag, weak: true);
    }

    /**
     * Whether an `If-Match` header matches the tag, by strong comparison: a `W/` tag never matches.
     */
    public static function match(string $header, string $tag): bool
    {
        return self::matches($header, $tag, weak: false);
    }

    private static function matches(string $header, string $tag, bool $weak): bool
    {
        if (trim($header) === '*') {
            return true;
        }

        $current = self::identity($tag, $weak);

        foreach (explode(',', $header) as $candidate) {
            if ($current !== null && self::identity(trim($candidate), $weak) === $current) {
                return true;
            }
        }

        return false;
    }

    /**
     * The tag without its `-gzip` suffix, and without `W/` for a weak comparison; null for a weak tag otherwise.
     */
    private static function identity(string $tag, bool $weak): ?string
    {
        if (str_starts_with($tag, 'W/')) {
            if (!$weak) {
                return null;
            }

            $tag = substr($tag, 2);
        }

        return str_ends_with($tag, self::GZIP . '"') ? substr($tag, 0, -strlen(self::GZIP) - 1) . '"' : $tag;
    }
}
