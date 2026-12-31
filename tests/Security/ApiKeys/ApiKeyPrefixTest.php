<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use InvalidArgumentException;
use Orbel\Security\ApiKeys\ApiKeyPrefix;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ApiKeyPrefixTest extends TestCase
{
    #[TestWith(['ab'], 'two characters')]
    #[TestWith(['a1234567890123456789'], 'twenty characters')]
    public function testAcceptsAShortWord(string $setting): void
    {
        self::assertSame($setting, ApiKeyPrefix::of($setting)->value);
    }

    #[TestWith([''], 'nothing')]
    #[TestWith(['a'], 'one character')]
    #[TestWith(['a12345678901234567890'], 'twenty-one characters')]
    #[TestWith(['1acme'], 'a digit first')]
    #[TestWith(['Acme'], 'a capital')]
    #[TestWith(['acme_shop'], 'an underscore')]
    public function testRefusesAnotherOneAndNamesTheSetting(string $setting): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('API_KEY_PREFIX');

        ApiKeyPrefix::of($setting);
    }
}
