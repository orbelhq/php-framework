<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\SignIn;

use Orbel\Security\NextStep;
use Orbel\Security\SessionStart;
use Orbel\Security\SignIn\MfaEnrollments;
use Orbel\Security\SignIn\SecondProofRefusal;
use Orbel\Security\SignIn\SecondProofRefused;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\MfaSite;
use PHPUnit\Framework\TestCase;

final class SecondProofsTest extends TestCase
{
    public function testAsksForTheCodeOfAUserWhoHasAPhone(): void
    {
        $answer = MfaSite::on(TestDatabase::withCrates('sqlite:'))->firstProof(new SessionStart('ada'));

        self::assertInstanceOf(NextStep::class, $answer);
        self::assertSame(['totp', false], [$answer->step, $answer->needsEnrollmentCode]);
    }

    public function testAsksToAddAPhoneFirst(): void
    {
        $answer = MfaSite::on(TestDatabase::withCrates('sqlite:'))->firstProof(new SessionStart('tom'));

        self::assertInstanceOf(NextStep::class, $answer);
        self::assertSame(['totp_enrollment', false], [$answer->step, $answer->needsEnrollmentCode]);
    }

    public function testSaysThatTheCodeOfTheTeamIsNeeded(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        self::openForOneDay($site, 'tom');

        $answer = $site->firstProof(new SessionStart('tom'));

        self::assertInstanceOf(NextStep::class, $answer);
        self::assertTrue($answer->needsEnrollmentCode);
    }

    public function testNamesTheUserWhoAddsAPhone(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        $code = self::openForOneDay($site, 'tom');

        self::assertSame('tom', self::userWhoEnrolls($site, $site->begin('tom'), $code));
    }

    public function testRefusesAnotherCodeThanTheOneOfTheTeam(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        self::openForOneDay($site, 'tom');

        $this->expectExceptionObject(SecondProofRefusal::WrongEnrollmentCode->error());

        self::userWhoEnrolls($site, $site->begin('tom'), '0000');
    }

    public function testUsesTheCodeOfTheTeamOnce(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        self::openForOneDay($site, 'ada');

        $site->finish($site->begin('ada'));

        $codes = $site->database->reads()->rows('SELECT user_id FROM mfa_enrollments WHERE code_hash IS NOT NULL');
        self::assertSame([], $codes);
    }

    public function testRefusesAnUnknownSignIn(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));

        $this->expectException(SecondProofRefused::class);
        $this->expectExceptionMessage('This sign in is over.');

        self::userWhoEnrolls($site, 'unknown', '');
    }

    private static function openForOneDay(MfaSite $site, string $userId): string
    {
        $transaction = $site->database->transaction;
        $enrollments = new MfaEnrollments($transaction);

        return $transaction->run(static fn(): string => $enrollments->openForOneDay($userId, $site->clock->now()));
    }

    private static function userWhoEnrolls(MfaSite $site, string $token, string $code): string
    {
        return $site->database->transaction->run(
            static fn(): string => $site->secondProofs->userWhoEnrolls($token, $code, $site->clock->now()),
        );
    }
}
