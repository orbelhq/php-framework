<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use DateTimeImmutable;
use Orbel\Security\BearerToken;
use Orbel\Testing\TestUsers;
use PHPUnit\Framework\TestCase;

final class TestUsersTest extends TestCase
{
    public function testKnowsThePeopleOfTheTest(): void
    {
        $users = new TestUsers();

        $token = BearerToken::in($users->signIn('ann'));

        self::assertSame('ann', $users->userId($token->hash ?? '', new DateTimeImmutable()));
    }

    public function testKnowsNobodyElse(): void
    {
        self::assertSame('', new TestUsers()->userId('other', new DateTimeImmutable()));
    }
}
