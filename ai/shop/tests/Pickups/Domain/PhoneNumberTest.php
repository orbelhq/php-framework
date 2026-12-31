<?php

declare(strict_types=1);

namespace App\Tests\Pickups\Domain;

use App\Pickups\Domain\Errors\InvalidPhoneNumber;
use App\Pickups\Domain\PhoneNumber;
use PHPUnit\Framework\TestCase;

final class PhoneNumberTest extends TestCase
{
    public function testInvalidPhoneNumberAccepts8Digits(): void
    {
        self::assertSame('+12345678', new PhoneNumber('+12345678')->value);
    }

    public function testInvalidPhoneNumberAccepts15Digits(): void
    {
        self::assertSame('+123456789012345', new PhoneNumber('+123456789012345')->value);
    }

    public function testInvalidPhoneNumberRejectsANumberWithoutItsCountry(): void
    {
        $this->expectException(InvalidPhoneNumber::class);
        new PhoneNumber('0612345678');
    }

    public function testInvalidPhoneNumberRejects7Digits(): void
    {
        $this->expectException(InvalidPhoneNumber::class);
        new PhoneNumber('+1234567');
    }

    public function testInvalidPhoneNumberRejects16Digits(): void
    {
        $this->expectException(InvalidPhoneNumber::class);
        new PhoneNumber('+1234567890123456');
    }
}
