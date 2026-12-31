<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use Orbel\Security\ApiKeys\ApiKey;
use Orbel\Security\ApiKeys\ApiKeyPrefix;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ApiKeyTest extends TestCase
{
    /** The checksum comes from Python: `zlib.crc32`, then base 62. */
    private const string KEY = 'acme_T2k3yOfTheTillInTheShop0123456789abcdefghij08lZPn';

    public function testReadsAKeyWithItsChecksum(): void
    {
        self::assertSame(hash('sha256', self::KEY), ApiKey::in('Bearer ' . self::KEY)?->hash);
    }

    public function testMakesAKeyThatItReads(): void
    {
        $key = ApiKey::random(ApiKeyPrefix::of('acme'));

        self::assertMatchesRegularExpression('/\Aacme_[0-9A-Za-z]{49}\z/', $key->value);
        self::assertSame($key->hash, ApiKey::in("bearer {$key->value}")?->hash);
        self::assertNotSame($key->value, ApiKey::random(ApiKeyPrefix::of('acme'))->value);
    }

    #[TestWith(['Bearer '], 'nothing')]
    #[TestWith([self::KEY], 'no scheme')]
    #[TestWith(['Basic ' . self::KEY], 'another scheme')]
    #[TestWith(['Bearer ' . self::KEY . '0'], 'one more character')]
    #[TestWith(['Bearer acme_T2k3yOfTheTillInTheShop0123456789abcdefghij08lZPA'], 'a wrong checksum')]
    #[TestWith(['Bearer Acme_T2k3yOfTheTillInTheShop0123456789abcdefghij08lZPn'], 'a capital in the prefix')]
    public function testReadsNothingElse(string $authorization): void
    {
        self::assertNull(ApiKey::in($authorization));
    }
}
