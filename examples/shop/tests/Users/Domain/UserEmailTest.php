<?php

declare(strict_types=1);

namespace App\Tests\Users\Domain;

use App\Users\Domain\Errors\InvalidEmail;
use App\Users\Domain\UserEmail;
use PHPUnit\Framework\TestCase;

final class UserEmailTest extends TestCase
{
    public function testInvalidEmailAccepts(): void
    {
        self::assertSame('ann@example.com', new UserEmail('Ann@example.com')->value);
    }

    public function testInvalidEmailRejects(): void
    {
        $this->expectException(InvalidEmail::class);
        new UserEmail('ann');
    }
}
