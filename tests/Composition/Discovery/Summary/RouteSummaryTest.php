<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Discovery\Summary;

use Accounts\Users\Application\CreateUser;
use Accounts\Users\Application\TeamOnly;
use Closure;
use Market\Orders\Application\MarkOrderPaid;
use Orbel\Composition\Discovery\Summary\Access;
use Orbel\Composition\Discovery\Summary\RouteSummary;
use Orbel\Http\Webhooks\Webhook;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Security\ApiKeys\ApiKeys;
use Paperwork\Documents\Application\AddDocument;
use Payments\Transfers\Application\TransferQueries;
use PHPUnit\Framework\TestCase;

final class RouteSummaryTest extends TestCase
{
    public function testAsksToSignInWhenTheRouteSaysNothing(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class));

        self::assertSame(['POST', '/v1/users', Access::SignedIn], [$route->method, $route->path, $route->access]);
        self::assertSame([CreateUser::class, 'run', 'Users'], [$route->action, $route->actionMethod, $route->domain]);
        self::assertSame([[], [], []], [$route->guards, $route->accepts, $route->files]);
        self::assertSame([null, null, null], [$route->feature, $route->otherwise, $route->deprecation]);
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

    public function testShowsWhatAnAiReadsToChooseATool(): void
    {
        $tool = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class)->tool('Adds a user.'));
        $other = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class));

        self::assertSame(['Adds a user.', null], [$tool->tool, $other->tool]);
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

    public function testShowsTheLargestBodyAndPage(): void
    {
        $usual = self::of(static fn(): Route => Route::get('/v1/transfers', TransferQueries::class, 'listTransfers'));
        $larger = self::of(static fn(): Route => Route::get('/v1/transfers', TransferQueries::class, 'listTransfers')
            ->maxBody('5 MB')
            ->maxPageSize(500));

        self::assertSame([1_048_576, 100], [$usual->maxBodyBytes, $usual->maxPageSize]);
        self::assertSame([5_242_880, 500], [$larger->maxBodyBytes, $larger->maxPageSize]);
    }

    public function testGivesNoPageToWhatIsNotAList(): void
    {
        self::assertNull(self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class))->maxPageSize);
    }

    public function testShowsTheActionThatAnswersWhileTheFeatureIsClosed(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class)
            ->feature('new-users', otherwise: MarkOrderPaid::class));

        self::assertSame(['new-users', MarkOrderPaid::class], [$route->feature, $route->otherwise]);
    }

    public function testShowsTheLargestFile(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/documents', AddDocument::class));

        self::assertSame('[{"field":"file","maxMegabytes":1}]', json_encode($route->files, JSON_THROW_ON_ERROR));
        self::assertSame([], self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class))->files);
    }

    public function testCountsTheFilesInTheLargestBody(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/documents', AddDocument::class)->maxBody('8 MB'));

        self::assertSame(9 << 20, $route->maxBodyBytes);
    }

    public function testShowsTheEndOfAnAddress(): void
    {
        $route = self::of(static fn(): Route => Route::post('/v1/users', CreateUser::class)
            ->deprecated(since: '2026-01-15', until: '2026-06-30', guide: 'https://example.com/v2'));

        self::assertSame(
            '{"since":"2026-01-15","until":"2026-06-30","guide":"https://example.com/v2"}',
            json_encode($route->deprecation, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    public function testShowsThatAWebhookIsSigned(): void
    {
        $route = self::of(static fn(): Webhook => Webhook::receive('/v1/webhooks/cards', 'CARD_WEBHOOK_SECRET')
            ->on('payment.succeeded', MarkOrderPaid::class));

        self::assertSame([Access::Signature, null], [$route->access, $route->action]);
        self::assertSame([[], null], [$route->files, $route->maxPageSize]);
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
