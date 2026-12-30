<?php

declare(strict_types=1);

namespace Orbel\Security;

use LogicException;
use SensitiveParameter;

/** For a secret that must be read again, such as the key of another service. A password is hashed. */
final class Crypt
{
    /** @var list<Encrypter> the first one encrypts, and each one decrypts */
    private static array $encrypters = [];

    public static function encrypt(#[SensitiveParameter] string $text): string
    {
        return self::encrypters()[0]->encrypt($text);
    }

    /** @throws DecryptionFailed */
    public static function decrypt(string $encrypted): string
    {
        $failure = null;

        foreach (self::encrypters() as $encrypter) {
            try {
                return $encrypter->decrypt($encrypted);
            } catch (DecryptionFailed $failed) {
                $failure = $failed;
            }
        }

        throw $failure;
    }

    /**
     * @internal
     * @param list<string> $keys the new one first
     */
    public static function start(#[SensitiveParameter] array $keys): void
    {
        self::$encrypters = array_map(static fn(string $key): Encrypter => new Encrypter($key, 'orbel crypt'), $keys);
    }

    /** @return non-empty-list<Encrypter> */
    private static function encrypters(): array
    {
        return self::$encrypters === []
            ? throw new LogicException('Crypt has no key. Give ENCRYPTION_KEY in an environment variable (J56).')
            : self::$encrypters;
    }
}
