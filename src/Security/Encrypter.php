<?php

declare(strict_types=1);

namespace Orbel\Security;

use RuntimeException;
use SensitiveParameter;

/**
 * Without the key, nobody reads the text, and nobody changes it unseen.
 *
 * @internal
 */
final readonly class Encrypter
{
    private const string METHOD = 'aes-256-gcm';

    private const int NONCE = 12;

    private const int TAG = 16;

    private string $key;

    /** @param string $use what it encrypts, so that one secret used twice gives two keys */
    public function __construct(#[SensitiveParameter] string $secret, string $use)
    {
        $this->key = hash_hkdf('sha256', $secret, 32, $use);
    }

    public function encrypt(string $text): string
    {
        $nonce = random_bytes(self::NONCE);
        $encrypted = openssl_encrypt(
            $text,
            self::METHOD,
            $this->key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            tag_length: self::TAG,
        );

        $isSealed = is_string($encrypted) && is_string($tag);

        return base64_encode($isSealed ? $nonce . $tag . $encrypted : throw new RuntimeException('OpenSSL refused.'));
    }

    public function decrypt(string $encrypted): string
    {
        $bytes = (string) base64_decode($encrypted, true);
        $text = openssl_decrypt(
            substr($bytes, self::NONCE + self::TAG),
            self::METHOD,
            $this->key,
            OPENSSL_RAW_DATA,
            substr($bytes, 0, self::NONCE),
            substr($bytes, self::NONCE, self::TAG),
        );

        if ($text === false) {
            throw new RuntimeException('An encrypted text was changed, or has another key.');
        }

        return $text;
    }
}
