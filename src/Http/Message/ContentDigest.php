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

    /**
     * @param iterable<string> $pieces the ones of the body
     * @return bool true also when there is neither a header nor a body
     */
    public static function isRight(string $header, iterable $pieces): bool
    {
        $hash = hash_init('sha256');
        $isEmpty = true;

        foreach ($pieces as $piece) {
            hash_update($hash, $piece);
            $isEmpty = false;
        }

        if ($header === '') {
            return $isEmpty;
        }

        $expected = ':' . base64_encode(hash_final($hash, binary: true)) . ':';

        preg_match_all(self::SHA_256, $header, $found);

        return hash_equals($expected, implode(',', $found[1]));
    }
}
