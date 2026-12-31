<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use Closure;
use Desk\Badges\Application\SignInWithBadge;
use LogicException;
use Orbel\Routing\MfaExemptions;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Security\SignIn\FinishSignIn;
use Orbel\Security\SignIn\Mfa;
use Orbel\Tests\Routing\Library\SignInWithCard;
use Orbel\Tests\Security\Phones;
use PHPUnit\Framework\TestCase;

final class MfaExemptionsTest extends TestCase
{
    public function testExemptsTheActionWhoseRouteSaysIt(): void
    {
        $mfa = self::addTo([], static fn(): Route
            => Route::post('/v1/badge-sessions', SignInWithBadge::class, 201)->withoutMfa());

        self::assertFalse($mfa->isAskedAfter(SignInWithBadge::class));
    }

    public function testAsksAfterTheOtherActions(): void
    {
        $mfa = self::addTo([], static function (): void {
            Route::post('/v1/badge-sessions', SignInWithBadge::class, 201);
            Route::post('/v1/mfa-sessions', FinishSignIn::class, 201);
        });

        self::assertTrue($mfa->isAskedAfter(SignInWithBadge::class));
    }

    public function testKeepsTheExemptionsOfThePackage(): void
    {
        $mfa = self::addTo([SignInWithCard::class], static function (): void {
            Route::post('/v1/card-sessions', SignInWithCard::class, 201);
            Route::post('/v1/badge-sessions', SignInWithBadge::class, 201)->withoutMfa();
        });

        self::assertSame([Mfa::SECOND_PROOF, SignInWithCard::class, SignInWithBadge::class], $mfa->openers());
    }

    public function testRefusesAnExemptionThatNoRouteUses(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(SignInWithCard::class . ' is exempted from the second proof, and no route');

        self::addTo([SignInWithCard::class], static fn(): Route
            => Route::post('/v1/badge-sessions', SignInWithBadge::class, 201));
    }

    public function testRefusesAnExemptionOnOneOfTwoRoutes(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('POST /v1/door-sessions: another route of ' . SignInWithBadge::class);

        self::addTo([], static function (): void {
            Route::post('/v1/badge-sessions', SignInWithBadge::class, 201)->withoutMfa();
            Route::post('/v1/door-sessions', SignInWithBadge::class, 201);
        });
    }

    public function testRefusesAnActionThatCannotGiveTheNextStep(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(SignInWithCard::class . ' returns NewSession|NextStep (J31).');

        self::addTo([], static fn(): Route => Route::post('/v1/card-sessions', SignInWithCard::class, 201));
    }

    /**
     * @param list<class-string> $exempted by the lines of a package
     * @param Closure(): mixed $routes
     */
    private static function addTo(array $exempted, Closure $routes): Mfa
    {
        return MfaExemptions::addTo(new Mfa(new Phones([]), $exempted), RouteCollector::in($routes, 'x')->routes);
    }
}
