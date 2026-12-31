<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Security\Authentication;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AuthenticationTest extends TestCase
{
    #[TestWith(['2026-12-30T02:50:00.001Z', true], 'less than 10 minutes ago')]
    #[TestWith(['2026-12-30T02:50:00.000Z', false], '10 minutes ago')]
    public function testIsRecentDuringTenMinutes(string $signedInAt, bool $isRecent): void
    {
        $caller = new Caller(new DateTimeImmutable('2026-12-30T03:00:00Z'), 'ada');

        $known = new Authentication($caller, new DateTimeImmutable($signedInAt));

        self::assertSame($isRecent, $known->isRecent());
    }

    public function testIsNotRecentWhenNobodyIsSignedIn(): void
    {
        self::assertFalse(new Authentication(new Caller(new DateTimeImmutable()))->isRecent());
    }
}
