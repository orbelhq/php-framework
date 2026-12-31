<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\SignIn;

use Desk\Badges\Application\SignInWithBadge;
use Orbel\Security\NewSession;
use Orbel\Security\SessionStart;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use Orbel\Tests\Security\MfaSite;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class MfaTest extends TestCase
{
    public function testAsksNothingMoreAfterAnActionThatTheProjectExempts(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));

        $answer = $site->firstProof(new SessionStart('ada'), SignInWithBadge::class);

        self::assertInstanceOf(NewSession::class, $answer);
        self::assertSame('ada', $site->holder($answer->token));
    }

    public function testDoesNotTrustTheNameOfAnExemptedAction(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));

        $answer = $site->firstProof(new SessionStart('ada'), 'Other\SignInWithBadge');

        self::assertNotInstanceOf(NewSession::class, $answer);
    }

    public function testEndsTheSessionsOfAnActionThatIsNotExemptedAnyMore(): void
    {
        $site = MfaSite::on(TestDatabase::withCrates('sqlite:'));
        $answer = $site->firstProof(new SessionStart('ada'), SignInWithBadge::class);
        self::assertInstanceOf(NewSession::class, $answer);

        self::assertSame('', $site->withoutExemption()->holder($answer->token));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsTheSessionsFromBeforeTheMfa(string $server): void
    {
        self::assertBothEnd(MfaSite::beforeTheMfa(TestDatabase::withCrates($server)));
    }

    public function testEndsTheSessionsOfRedisFromBeforeTheMfa(): void
    {
        self::assertBothEnd(MfaSite::beforeTheMfa(TestDatabase::withCrates('sqlite:'), TestRedis::empty()));
    }

    /** Also the one of an action that is exempted later: nobody checked it for that. */
    private static function assertBothEnd(MfaSite $before): void
    {
        $opened = array_map(static function (string $action) use ($before): string {
            $answer = $before->firstProof(new SessionStart('ada'), $action);

            return $answer instanceof NewSession ? $answer->token : '';
        }, ['Shop\SignIn', SignInWithBadge::class]);
        self::assertSame(['ada', 'ada'], array_map($before->holder(...), $opened));

        $after = $before->withMfa();

        self::assertSame(['', ''], array_map($after->holder(...), $opened));
        self::assertSame([0, 0], [$after->countOpen('ada'), $after->countListed('ada')]);
        self::assertSame('ada', $after->holder($after->finish($after->begin('ada'))));
    }
}
