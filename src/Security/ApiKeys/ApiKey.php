<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use Random\Randomizer;

/**
 * `acme_`, then 43 characters at random, then 6 that a scanner can check without the database (J9).
 *
 * @internal
 */
final readonly class ApiKey
{
    private const string DIGITS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    private const int RANDOM_LENGTH = 43;

    private const int CHECKSUM_LENGTH = 6;

    private const string PATTERN = ApiKeyPrefix::PATTERN . '_([0-9A-Za-z]{' . self::RANDOM_LENGTH . '})'
        . '([0-9A-Za-z]{' . self::CHECKSUM_LENGTH . '})';

    public string $hash;

    private function __construct(public string $value)
    {
        $this->hash = hash('sha256', $value);
    }

    public static function random(ApiKeyPrefix $prefix): self
    {
        $random = new Randomizer()->getBytesFromString(self::DIGITS, self::RANDOM_LENGTH);

        return new self("{$prefix->value}_{$random}" . self::checksum($random));
    }

    /** @return ?self null when this header holds something else */
    public static function in(string $authorization): ?self
    {
        $isWritten = preg_match('/\A(?i:Bearer) +(' . self::PATTERN . ')\z/', $authorization, $found) === 1;

        return $isWritten && self::checksum($found[2]) === $found[3] ? new self($found[1]) : null;
    }

    private static function checksum(string $random): string
    {
        $rest = crc32($random);
        $digits = '';

        while (strlen($digits) < self::CHECKSUM_LENGTH) {
            $digits = self::DIGITS[$rest % strlen(self::DIGITS)] . $digits;
            $rest = intdiv($rest, strlen(self::DIGITS));
        }

        return $digits;
    }
}
