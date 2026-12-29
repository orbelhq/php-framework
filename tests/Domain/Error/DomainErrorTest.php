<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain\Error;

use Orbel\Domain\Error\Conflict;
use Orbel\Domain\Error\DomainError;
use Orbel\Domain\Error\Invalid;
use Orbel\Domain\Error\Missing;
use Orbel\Tests\Domain\Parcels\CountryCode;
use Orbel\Tests\Domain\Parcels\CountryCodeInvalid;
use Orbel\Tests\Domain\Parcels\ParcelLost;
use Orbel\Tests\Domain\Parcels\ParcelNotFound;
use Orbel\Tests\Domain\Parcels\SMSCode2Expired;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DomainErrorTest extends TestCase
{
    /**
     * @param class-string<DomainError> $refusal
     * @param class-string<DomainError> $kind
     */
    #[TestWith([CountryCodeInvalid::class, Invalid::class, 'country_code_invalid'], 'a wrong value')]
    #[TestWith([ParcelLost::class, Conflict::class, 'parcel_lost'], 'a conflict')]
    #[TestWith([ParcelNotFound::class, Missing::class, 'parcel_not_found'], 'a missing thing')]
    #[TestWith([SMSCode2Expired::class, Conflict::class, 'sms_code2_expired'], 'a name with capitals and a digit')]
    public function testHasAKindAndACodeThatFollowsItsName(string $refusal, string $kind, string $code): void
    {
        $error = new $refusal();

        self::assertInstanceOf($kind, $error);
        self::assertSame($code, $error->errorCode());
    }

    #[TestWith(['CI', false], 'a right code')]
    #[TestWith(['Ivory Coast', true], 'a wrong code')]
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
