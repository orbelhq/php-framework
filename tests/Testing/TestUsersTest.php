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

        self::assertSame('ann', $users->find($token->hash ?? '', new DateTimeImmutable())?->id);
    }

    public function testKnowsNobodyElse(): void
    {
        self::assertNull(new TestUsers()->find('other', new DateTimeImmutable()));
    }
}
