<?php

declare(strict_types=1);

namespace Orbel\Security;

use Orbel\Security\Limits\ConcurrencyLimit;
use RuntimeException;
use SensitiveParameter;

/** It does not know whose password it is. */
final class Password
{
    private const array COST = ['memory_cost' => 19_456, 'time_cost' => 2, 'threads' => 1];

    /** Verified when there is nobody, so that the time of the answer does not say it. */
    private const string HASH_OF_NOBODY
        = '$argon2id$v=19$m=19456,t=2,p=1$OGZEUUNYVHdSTENRMzlRVg$ZYWGUujmRVAAgijbaqKbyl7dPh6Kd315jyLn8fdYhxY';

    /** @throws WeakPassword */
    public static function hash(#[SensitiveParameter] string $text): string
    {
        self::refuseWeak($text);

        return self::limit()->run(static fn(): string => password_hash($text, PASSWORD_ARGON2ID, self::COST));
    }

    /**
     * Without a hash, because nobody has this email for example, it is false after the same time.
     *
     * @phpstan-assert-if-true non-empty-string $hash
     */
    public static function verify(#[SensitiveParameter] string $text, ?string $hash): bool
    {
        $isKnown = $hash !== null && $hash !== '';
        $against = $isKnown ? $hash : self::HASH_OF_NOBODY;

        return self::limit()->run(static fn(): bool => password_verify($text, $against)) && $isKnown;
    }

    public static function generate(): string
    {
        return strtr(base64_encode(random_bytes(18)), '+/', '-_');
    }

    private static function refuseWeak(#[SensitiveParameter] string $text): void
    {
        $length = mb_strlen($text, 'UTF-8');

        if ($length < 12 || $length > 128) {
            throw new WeakPassword('A password has 12 to 128 characters.');
        }

        if (str_contains(self::knownPasswords(), "\n" . mb_strtolower($text, 'UTF-8') . "\n")) {
            throw new WeakPassword('Too many people use this password. Choose another one.');
        }
    }

    /** @return string one on each line, after an empty one */
    private static function knownPasswords(): string
    {
        $known = file_get_contents(__DIR__ . '/known-passwords.txt');

        return $known === false ? throw new RuntimeException('The known passwords cannot be read.') : "\n{$known}";
    }

    /** Each one takes 19 MB. */
    private static function limit(): ConcurrencyLimit
    {
        return new ConcurrencyLimit('password', places: 4, seconds: 3);
    }
}
