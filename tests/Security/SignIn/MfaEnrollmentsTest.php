<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\SignIn;

use Closure;
use DateTimeImmutable;
use Orbel\Persistence\Row;
use Orbel\Security\SessionStart;
use Orbel\Security\SignIn\EnrollmentAccess;
use Orbel\Security\SignIn\MfaEnrollments;
use Orbel\Security\SignIn\PendingSignIn;
use Orbel\Security\SignIn\SecondProofRefusal;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class MfaEnrollmentsTest extends TestCase
{
    public function testLetsAUserWhoNeverSignedInAddItsFirstPhone(): void
    {
        $access = self::accessAfter('email_otp', static fn(MfaEnrollments $enrollments) => null);

        self::assertSame(EnrollmentAccess::Allowed, $access);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAMailboxAloneOnceTheUserSignedIn(string $server): void
    {
        $access = self::accessAfter('email_otp', self::signIn(...), $server);

        self::assertSame(EnrollmentAccess::Refused, $access);
    }

    public function testAcceptsAPasswordThatTheUserHadBefore(): void
    {
        self::assertSame(EnrollmentAccess::Allowed, self::accessAfter('password', self::signIn(...)));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAPasswordThatTheMailboxChose(string $server): void
    {
        $access = self::accessAfter('password', static function (MfaEnrollments $enrollments): void {
            self::signIn($enrollments);
            $enrollments->notePasswordByEmail('ada');
        }, $server);

        self::assertSame(EnrollmentAccess::Refused, $access);
    }

    public function testAcceptsTheFirstPasswordOfAnInvitedUser(): void
    {
        $access = self::accessAfter('password', static function (MfaEnrollments $enrollments): void {
            $enrollments->notePasswordByEmail('ada');
            self::signIn($enrollments);
        });

        self::assertSame(EnrollmentAccess::Allowed, $access);
    }

    public function testAcceptsTheFirstPasswordOfAUserWhomTheTeamInvitedAgain(): void
    {
        $access = self::accessAfter('password', static function (MfaEnrollments $enrollments): void {
            self::openByTheTeam($enrollments);
            $enrollments->notePasswordByEmail('ada');
            $enrollments->close('ada');
            self::signIn($enrollments);
        });

        self::assertSame(EnrollmentAccess::Allowed, $access);
    }

    public function testKeepsNothingOfAnErasedUser(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $enrollments = new MfaEnrollments($database->transaction);

        $database->transaction->run(static function () use ($enrollments): void {
            $enrollments->noteSignIn('ada', new MovingClock()->now());
            $enrollments->noteSignIn('tom', new MovingClock()->now());
            $enrollments->remove('ada');
        });

        $rows = $database->reads()->rows('SELECT user_id FROM mfa_enrollments');
        self::assertSame(['tom'], array_map(static fn(Row $row): string => $row->text('user_id'), $rows));
    }

    public function testKeepsTheMomentOfTheFirstSignIn(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $enrollments = new MfaEnrollments($database->transaction);

        $database->transaction->run(static function () use ($enrollments): void {
            $enrollments->noteSignIn('ada', new MovingClock()->now());
            $enrollments->noteSignIn('ada', new MovingClock()->now()->modify('+1 day'));
        });

        $rows = $database->reads()->rows('SELECT signed_in_at FROM mfa_enrollments');
        $times = array_map(static fn(Row $row): DateTimeImmutable => $row->time('signed_in_at'), $rows);
        self::assertEquals([new MovingClock()->now()], $times);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAsksForTheCodeOfTheTeamEvenAfterAKnownPassword(string $server): void
    {
        $access = self::accessAfter('password', self::openByTheTeam(...), $server);

        self::assertSame(EnrollmentAccess::WithCode, $access);
    }

    public function testEndsTheCodeOfTheTeamAfterADay(): void
    {
        $transaction = TestDatabase::withCrates('sqlite:')->transaction;
        $enrollments = new MfaEnrollments($transaction);

        $access = $transaction->run(static function () use ($enrollments): EnrollmentAccess {
            self::openByTheTeam($enrollments);

            return $enrollments->access(self::signedBy('password'), new MovingClock()->now()->modify('+1 day'));
        });

        self::assertSame(EnrollmentAccess::Refused, $access);
    }

    public function testReadsTheCodeOfTheTeamAsPeopleTypeIt(): void
    {
        $this->expectNotToPerformAssertions();

        self::check(static fn(string $code): string => strtoupper(str_replace('-', ' ', $code)));
    }

    public function testRefusesAnotherCode(): void
    {
        $this->expectExceptionObject(SecondProofRefusal::WrongEnrollmentCode->error());

        self::check(static fn(string $code): string => strrev($code) . '0');
    }

    public function testRefusesTheUserWhoHasNoRightToIt(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $enrollments = new MfaEnrollments($database->transaction);

        $this->expectExceptionObject(SecondProofRefusal::EnrollmentRefused->error());

        $database->transaction->run(static function () use ($enrollments): void {
            self::signIn($enrollments);
            $enrollments->check(self::signedBy('email_otp'), '', new MovingClock()->now());
        });
    }

    /** @param Closure(string): string $typed */
    private static function check(Closure $typed): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $enrollments = new MfaEnrollments($database->transaction);
        $now = new MovingClock()->now();

        $database->transaction->run(static function () use ($enrollments, $typed, $now): void {
            $code = $enrollments->openForOneDay('ada', $now);
            $enrollments->check(self::signedBy('password'), $typed($code), $now);
        });
    }

    /** @param Closure(MfaEnrollments): mixed $past */
    private static function accessAfter(
        string $method,
        Closure $past,
        string $server = 'sqlite:',
    ): EnrollmentAccess {
        $transaction = TestDatabase::withCrates($server)->transaction;
        $enrollments = new MfaEnrollments($transaction);

        return $transaction->run(static function () use ($method, $past, $enrollments): EnrollmentAccess {
            $past($enrollments);

            return $enrollments->access(self::signedBy($method), new MovingClock()->now());
        });
    }

    private static function signIn(MfaEnrollments $enrollments): void
    {
        $enrollments->noteSignIn('ada', new MovingClock()->now());
    }

    private static function openByTheTeam(MfaEnrollments $enrollments): void
    {
        $enrollments->openForOneDay('ada', new MovingClock()->now());
    }

    private static function signedBy(string $method): PendingSignIn
    {
        return new PendingSignIn(new SessionStart('ada'), $method);
    }
}
