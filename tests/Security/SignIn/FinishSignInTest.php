<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\SignIn;

use Orbel\Persistence\Row;
use Orbel\Security\Limits\TooManyRequests;
use Orbel\Security\NextStep;
use Orbel\Security\SessionStart;
use Orbel\Security\SignIn\EnrollmentAccess;
use Orbel\Security\SignIn\PendingSignIn;
use Orbel\Security\SignIn\SecondProofRefusal;
use Orbel\Security\SignIn\SecondProofRefused;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\MfaSite;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class FinishSignInTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensTheSessionAfterTheSecondProof(string $server): void
    {
        $site = MfaSite::on(TestDatabase::withCrates($server));
        $waiting = $site->begin('ada');

        $session = $site->finish($waiting);

        self::assertSame(['', 'ada'], [$site->holder($waiting), $site->holder($session)]);
    }

    public function testNamesBothProofsInTheSession(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));

        $site->finish($site->begin('ada'));

        $rows = $site->database->reads()->rows('SELECT method, device_name FROM user_sessions');
        self::assertSame(
            ['password+mfa', 'Phone'],
            array_merge(...array_map(
                static fn(Row $row): array => [$row->text('method'), $row->text('device_name')],
                $rows,
            )),
        );
    }

    public function testRefusesAWrongCodeAndWaitsForTheRightOne(): void
    {
        Reader::ofTheLogs();
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        $waiting = $site->begin('ada');

        self::assertRefused(SecondProofRefusal::WrongCode, static fn(): string => $site->finish($waiting, '000000'));
        self::assertSame('ada', $site->holder($site->finish($waiting)));
    }

    public function testOpensOneSessionForEachFirstProof(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        $waiting = $site->begin('ada');
        $site->finish($waiting);

        self::assertRefused(SecondProofRefusal::SignInExpired, static fn(): string => $site->finish($waiting));
    }

    public function testEndsAfterFiveTries(): void
    {
        Reader::ofTheLogs();
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        $waiting = $site->begin('ada');

        self::giveFiveWrongCodes($site, $waiting);

        self::assertRefused(SecondProofRefusal::SignInExpired, static fn(): string => $site->finish($waiting));
    }

    public function testWaitsForTenMinutes(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        [$first, $second] = [$site->begin('ada'), $site->begin('ada')];

        $site->clock->advance('599 seconds');
        self::assertSame('ada', $site->holder($site->finish($first)));
        $site->clock->advance('1 second');
        self::assertRefused(SecondProofRefusal::SignInExpired, static fn(): string => $site->finish($second));
    }

    public function testAcceptsTwentyTriesPerHourForAUser(): void
    {
        Reader::ofTheLogs();
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));

        for ($signIn = 1; $signIn <= 4; $signIn++) {
            self::giveFiveWrongCodes($site, $site->begin('ada'));
        }

        self::assertRefused(SecondProofRefusal::WrongCode, static fn(): string => $site->finish($site->begin('tom')));
        $site->clock->advance('59 minutes');

        try {
            $site->finish($site->begin('ada'));
            self::fail('This user can still try.');
        } catch (TooManyRequests $error) {
            self::assertSame(60, $error->secondsLeft);
        }
    }

    public function testAcceptsTheUserAgainAfterAnHour(): void
    {
        Reader::ofTheLogs();
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));

        for ($signIn = 1; $signIn <= 4; $signIn++) {
            self::giveFiveWrongCodes($site, $site->begin('ada'));
        }

        $site->clock->advance('1 hour');

        self::assertSame('ada', $site->holder($site->finish($site->begin('ada'))));
    }

    public function testNotesARefusedCode(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        $logs = Reader::ofTheLogs();

        self::assertRefused(SecondProofRefusal::WrongCode, static fn(): string => $site->finish($site->begin('tom')));

        self::assertSame([['authn_login_fail', 'tom']], array_map(
            static fn(array $line): array => [$line['event.name'] ?? '', $line['user.id'] ?? ''],
            $logs->lines(),
        ));
    }

    /** Its first proof can be the password that was just replaced. */
    public function testRefusesARequestThatBeganBeforeTheEndOfTheSessions(): void
    {
        Reader::ofTheLogs();
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        $before = $site->caller();
        $site->clock->advance('1 second');
        $site->endAll('ada');
        $site->clock->advance('1 second');
        $waiting = $site->begin('ada');

        $this->expectExceptionObject(SecondProofRefusal::SignInExpired->error());

        $site->finish($waiting, caller: $before);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRemembersThatTheUserSignedIn(string $server): void
    {
        $site = MfaSite::on(TestDatabase::withCrates($server));
        $site->finish($site->begin('ada'));

        $byEmail = new PendingSignIn(new SessionStart('ada'), 'email_otp');
        $access = $site->database->transaction->run(
            static fn(): EnrollmentAccess => $site->enrollments->access($byEmail, $site->clock->now()),
        );

        self::assertSame(EnrollmentAccess::Refused, $access);
    }

    public function testEndsWithTheSessionsOfTheUser(): void
    {
        Reader::ofTheLogs();
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        [$ofAda, $ofTom] = [$site->begin('ada'), $site->begin('tom')];

        $site->endAll('ada');

        self::assertRefused(SecondProofRefusal::SignInExpired, static fn(): string => $site->finish($ofAda));
        self::assertRefused(SecondProofRefusal::WrongCode, static fn(): string => $site->finish($ofTom));
    }

    public function testChangesThePasswordOnlyWithTheSecondProof(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        $answer = $site->firstProof(new SessionStart('ada', newPasswordHash: 'new hash'));
        self::assertInstanceOf(NextStep::class, $answer);
        self::assertSame([], $site->users->passwords);

        $site->finish($answer->mfaToken);

        self::assertSame(['ada' => 'new hash'], $site->users->passwords);
    }

    public function testEndsTheOtherSignInsThatWaitWithANewPassword(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        $other = $site->begin('ada');
        $answer = $site->firstProof(new SessionStart('ada', newPasswordHash: 'new hash'));
        self::assertInstanceOf(NextStep::class, $answer);

        $site->finish($answer->mfaToken);

        self::assertRefused(SecondProofRefusal::SignInExpired, static fn(): string => $site->finish($other));
    }

    private static function giveFiveWrongCodes(MfaSite $site, string $waiting): void
    {
        for ($try = 1; $try <= 5; $try++) {
            self::assertRefused(SecondProofRefusal::WrongCode, static fn(): string => $site->finish($waiting, '0'));
        }
    }

    /** @param callable(): string $finish */
    private static function assertRefused(SecondProofRefusal $expected, callable $finish): void
    {
        try {
            $finish();
            self::fail('The second proof was accepted.');
        } catch (SecondProofRefused $error) {
            self::assertSame($expected, $error->refusal);
        }
    }
}
