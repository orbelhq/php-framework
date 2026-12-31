<?php

declare(strict_types=1);

namespace Orbel\Tests\Discovery\Summary;

use Accounts\Users\Application\CreateUser;
use Accounts\Users\Application\TeamOnly;
use Closure;
use Market\Orders\Application\MarkOrderPaid;
use Orbel\ApiKeys\ApiKeys;
use Orbel\Discovery\Summary\Access;
use Orbel\Discovery\Summary\RouteSummary;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Webhooks\Webhook;
use PHPUnit\Framework\TestCase;

final class RouteSummaryTest extends TestCase
{
    public function testAsksToSignInWhenTheRouteSaysNothing(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class));

        self::assertSame(['POST', '/v1/users', Access::SignedIn], [$route->method, $route->path, $route->access]);
        self::assertSame([CreateUser::class, 'run', 'Users'], [$route->action, $route->actionMethod, $route->domain]);
        self::assertSame([[], [], null], [$route->guards, $route->accepts, $route->feature]);
        self::assertEquals((object) [], $route->webhookActions);
        self::assertSame([false, false, 30], [$route->recentLogin, $route->withoutMfa, $route->timeoutSeconds]);
    }

    public function testShowsAnAddressThatIsOpenToEverybody(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class)->public());

        self::assertSame(Access::Public, $route->access);
    }

    public function testShowsWhatClosesAnAddress(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class)
            ->guard(TeamOnly::class)
            ->accepts(ApiKeys::class)
            ->recentLogin()
            ->feature('new-users'));

        self::assertSame([[TeamOnly::class], [ApiKeys::class]], [$route->guards, $route->accepts]);
        self::assertSame([true, 'new-users'], [$route->recentLogin, $route->feature]);
    }

    public function testShowsASignInWithoutASecondProof(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class)->withoutMfa());

        self::assertTrue($route->withoutMfa);
    }

    public function testShowsTheLimitsAndWhatTheyCount(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class)
            ->limit('5 per 15 minutes', per: ['email', 'ip'])
            ->timeout('2 minutes'));

        self::assertSame(
            '[{"requests":5,"seconds":900,"per":["email","ip"]}]',
            json_encode($route->limits, JSON_THROW_ON_ERROR),
        );
        self::assertSame(120, $route->timeoutSeconds);
    }

    public function testShowsThatAWebhookIsSigned(): void
    {
        $route = self::of(static fn(): Webhook => Webhook::receive('/v1/webhooks/cards', 'CARD_WEBHOOK_SECRET')
            ->on('payment.succeeded', MarkOrderPaid::class));

        self::assertSame([Access::Signature, null], [$route->access, $route->action]);
        self::assertEquals((object) ['payment.succeeded' => MarkOrderPaid::class], $route->webhookActions);
    }

    public function testShowsTheFieldWhosePasswordsNobodyCanTry(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class)
            ->limitSignInAttempts('email'));

        self::assertSame('email', $route->signInField);
    }

    public function testGivesNoDomainToARouteOfTheCore(): void
    {
        self::assertNull(self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class), null)->domain);
    }

    /** @param Closure(): object $declare */
    private static function of(Closure $declare, ?string $domain = 'Users'): RouteSummary
    {
        $routes = RouteCollector::in($declare, 'UserRoutes.php', $domain)->routes;

        return new RouteSummary($routes[0] ?? self::fail('No route.'));
    }
}
