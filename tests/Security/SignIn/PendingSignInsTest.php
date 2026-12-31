<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\SignIn;

use Orbel\Persistence\Row;
use Orbel\Security\SessionStart;
use Orbel\Security\SignIn\PendingSignIn;
use Orbel\Security\SignIn\PendingSignIns;
use Orbel\Security\SignIn\SecondProofRefusal;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;

final class PendingSignInsTest extends TestCase
{
    /** Two right codes at the same moment both read the sign in before one of them removes it. */
    public function testFinishesASignInOnce(): void
    {
        $transaction = TestDatabase::withCrates('sqlite:')->transaction;
        $pending = new PendingSignIns($transaction);
        $end = new MovingClock()->now();

        $this->expectExceptionObject(SecondProofRefusal::SignInExpired->error());

        $transaction->run(static function () use ($pending, $end): void {
            $token = $pending->add(new PendingSignIn(new SessionStart('ada'), 'password'), $end);
            $pending->finish($token);
            $pending->finish($token);
        });
    }

    public function testKeepsOnlyTheHashOfTheToken(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $pending = new PendingSignIns($database->transaction);
        $signIn = new PendingSignIn(new SessionStart('ada'), 'password');

        $token = $database->transaction->run(
            static fn(): string => $pending->add($signIn, new MovingClock()->now()),
        );

        $rows = $database->reads()->rows('SELECT token_hash FROM pending_sign_ins');
        $kept = array_map(static fn(Row $row): string => $row->text('token_hash'), $rows);
        self::assertSame([hash('sha256', $token)], $kept);
    }
}
