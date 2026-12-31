<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Security\Authentication;
use Orbel\Security\Session\SignedInUser;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AuthenticationTest extends TestCase
{
    #[TestWith(['2026-12-30T02:50:00.001Z', true], 'less than 10 minutes ago')]
    #[TestWith(['2026-12-30T02:50:00.000Z', false], '10 minutes ago')]
    public function testIsRecentDuringTenMinutes(string $signedInAt, bool $isRecent): void
    {
        $caller = new Caller(new DateTimeImmutable('2026-12-30T03:00:00Z'), 'ada');

        $known = new Authentication($caller, new SignedInUser('ada', new DateTimeImmutable($signedInAt), 'badge'));

        self::assertSame($isRecent, $known->isRecent());
    }

    #[TestWith(['pin', false])]
    #[TestWith(['pin+mfa', true])]
    #[TestDox('A recent session opened by $method opens the sensitive actions: $opens')]
    public function testAsksMoreThanAPin(string $method, bool $opens): void
    {
        $now = new DateTimeImmutable();

        $known = new Authentication(new Caller($now, 'ada'), new SignedInUser('ada', $now, $method));

        self::assertSame($opens, $known->isRecent());
    }

    #[TestWith(['password', true])]
    #[TestWith(['password+mfa', true])]
    #[TestWith(['email_otp+mfa', false])]
    #[TestWith(['email_otp', false])]
    #[TestDox('A session opened by $method: $isByPassword')]
    public function testKnowsWhetherThePasswordOpenedTheSession(string $method, bool $isByPassword): void
    {
        $now = new DateTimeImmutable();

        $known = new Authentication(new Caller($now, 'ada'), new SignedInUser('ada', $now, $method));

        self::assertSame($isByPassword, $known->isByPassword());
    }

    public function testHasNoPasswordWhenNobodyIsSignedIn(): void
    {
        self::assertFalse(new Authentication(new Caller(new DateTimeImmutable()))->isByPassword());
    }

    public function testIsNotRecentWhenNobodyIsSignedIn(): void
    {
        self::assertFalse(new Authentication(new Caller(new DateTimeImmutable()))->isRecent());
    }
}
