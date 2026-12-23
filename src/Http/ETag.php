<?php

declare(strict_types=1);

namespace Orbel\Http;

use Closure;
use InvalidArgumentException;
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

    /** The characters between the quotes of a tag: any visible one but the quote, a comma included. */
    private const string CHARACTERS = '[\x21\x23-\x7E\x80-\xFF]*';

    /** The bytes of the SHA-256 of the body that a tag keeps: 128 bits, a collision is out of reach. */
    private const int DIGEST_BYTES = 16;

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

        $digest = substr(hash('sha256', (string) $response->getBody(), true), 0, self::DIGEST_BYTES);

        return '"' . rtrim(strtr(base64_encode($digest), '+/', '-_'), '=') . '"';
    }

    /**
     * The tag of what a `GET` shows of a model: the version that the response names, or the tag of its JSON.
     *
     * @param Response<covariant object> $response
     */
    public static function shown(Response $response): string
    {
        return $response->tag() ?? self::of(JsonResponse::ok($response));
    }

    /**
     * The strong tag of a version: `3` is `"3"`.
     *
     * @throws InvalidArgumentException when the version holds a space, a quote or a control character, or ends as the
     *     tag of a gzip body does
     */
    public static function version(int|string $version): string
    {
        $isTag = preg_match('/^' . self::CHARACTERS . '\z/', (string) $version) === 1;

        return $isTag && !str_ends_with((string) $version, self::GZIP)
            ? sprintf('"%s"', $version)
            : throw new InvalidArgumentException(
                'A version has no space, quote nor control character, nor -gzip at its end.',
            );
    }

    /**
     * The versions that a header names by a strong tag.
     *
     * @return list<string>
     */
    public static function versions(string $header): array
    {
        $tags = array_filter(array_map(self::strong(...), self::listed($header)), is_string(...));

        return array_values(array_map(static fn(string $tag): string => substr($tag, 1, -1), $tags));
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
        return self::matches($header, $tag, self::weak(...));
    }

    /**
     * Whether an `If-Match` header matches the tag, by strong comparison: a `W/` tag never matches.
     */
    public static function match(string $header, string $tag): bool
    {
        return self::matches($header, $tag, self::strong(...));
    }

    /**
     * @param Closure(string): ?string $identity what two tags must share to match, null for a tag that never does
     */
    private static function matches(string $header, string $tag, Closure $identity): bool
    {
        if (trim($header) === '*') {
            return true;
        }

        $current = $identity($tag);

        return $current !== null && array_any(
            self::listed($header),
            static fn(string $candidate): bool => $identity($candidate) === $current,
        );
    }

    /**
     * The tags of a list (RFC 9110 §5.6.1), read up to the first that is not one.
     *
     * @return list<string>
     */
    private static function listed(string $header): array
    {
        preg_match_all('/\G[\s,]*((?:W\/)?"' . self::CHARACTERS . '")(?=\s*(?:,|\z))/', $header, $found);

        return $found[1];
    }

    /**
     * The identity of a tag for the weak comparison of RFC 9110 §8.8.3.2: `W/` is ignored.
     */
    private static function weak(string $tag): string
    {
        return self::plain(str_starts_with($tag, 'W/') ? substr($tag, 2) : $tag);
    }

    /**
     * The identity of a tag for the strong comparison: a weak tag has none.
     */
    private static function strong(string $tag): ?string
    {
        return str_starts_with($tag, 'W/') ? null : self::plain($tag);
    }

    /**
     * The tag without its `-gzip` suffix: the compressed body has the same identity.
     */
    private static function plain(string $tag): string
    {
        return str_ends_with($tag, self::GZIP . '"') ? substr($tag, 0, -strlen(self::GZIP) - 1) . '"' : $tag;
    }
}
