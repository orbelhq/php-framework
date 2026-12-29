<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Domain\Error;

use Orbel\Kernel\Domain\Error\Conflict;
use Orbel\Kernel\Domain\Error\DomainError;
use Orbel\Kernel\Domain\Error\Invalid;
use Orbel\Kernel\Domain\Error\Missing;
use Orbel\Kernel\Tests\Domain\Parcels\CountryCode;
use Orbel\Kernel\Tests\Domain\Parcels\CountryCodeInvalid;
use Orbel\Kernel\Tests\Domain\Parcels\ParcelLost;
use Orbel\Kernel\Tests\Domain\Parcels\ParcelNotFound;
use Orbel\Kernel\Tests\Domain\Parcels\SMSCode2Expired;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DomainErrorTest extends TestCase
{
    /**
     * @param class-string<DomainError> $refusal
     * @param class-string<DomainError> $kind
     */
    #[TestWith([CountryCodeInvalid::class, Invalid::class, 'country_code_invalid'])]
    #[TestWith([ParcelLost::class, Conflict::class, 'parcel_lost'])]
    #[TestWith([ParcelNotFound::class, Missing::class, 'parcel_not_found'])]
    #[TestWith([SMSCode2Expired::class, Conflict::class, 'sms_code2_expired'])]
    public function testHasAKindAndACodeThatFollowsItsName(string $refusal, string $kind, string $code): void
    {
        $error = new $refusal();

        self::assertInstanceOf($kind, $error);
        self::assertSame($code, $error->reason());
    }

    #[TestWith(['CI', false])]
    #[TestWith(['Ivory Coast', true])]
    public function testRefusesOnlyWhenItIsWrong(string $country, bool $isRefused): void
    {
        $sentence = '';

        try {
            new CountryCode($country);
        } catch (CountryCodeInvalid $refusal) {
            $sentence = $refusal->getMessage();
        }

        self::assertSame($isRefused ? 'A country code has two capital letters.' : '', $sentence);
    }

    public function testTakesASentenceThatNamesAValue(): void
    {
        self::assertSame('Parcel 42 is lost.', new ParcelLost('Parcel 42 is lost.')->getMessage());
    }
}
