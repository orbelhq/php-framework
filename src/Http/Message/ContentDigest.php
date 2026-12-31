<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

/**
 * What a caller says of the body that it sends (RFC 9530).
 *
 * @internal
 */
final class ContentDigest
{
    /** Among the digests of the header, the one in SHA-256 is the only one that counts. */
    private const string SHA_256 = '/(?:\A|,)[ \t]*sha-256=(:[A-Za-z0-9+\/=]*:)[ \t]*(?=,|\z)/';

    /** @return bool true also when there is neither a header nor a body */
    public static function isRight(string $header, string $body): bool
    {
        if ($header === '') {
            return $body === '';
        }

        $expected = ':' . base64_encode(hash('sha256', $body, binary: true)) . ':';

        preg_match_all(self::SHA_256, $header, $found);

        return hash_equals($expected, implode(',', $found[1]));
    }
}
