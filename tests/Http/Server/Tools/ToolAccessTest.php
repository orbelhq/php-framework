<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Tools;

use Orbel\Tests\Composition\Package\InstalledPackage;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class ToolAccessTest extends TestCase
{
    private const string PRIVATE_ROUTES = <<<'PHP'
        Route::get('/v1/hours', Look::class)->public()->tool('Shows the hours.');
        Route::get('/v1/orders', Look::class)->accepts(Badges::class)->tool('Shows the orders.');
        Route::get('/v1/refunds', Look::class)->accepts(Badges::class)->guard(ChiefOnly::class)->tool('Refunds.');
        Route::get('/v1/reports', Look::class)->accepts(Badges::class)->guard(ChiefOnly::class)->tool('Reports.');
        Route::get('/v1/robots', Look::class)->accepts(Robots::class)->tool('Shows the robots.');
        Route::get('/v1/secrets', Look::class)->accepts(Badges::class);
        PHP;

    private const string PUBLIC_WITH_A_GUARD = <<<'PHP'
        Route::get('/v1/hours', Look::class)->public()->guard(ChiefOnly::class)->tool('Shows the hours.');
        Route::get('/v1/orders', Look::class)->accepts(Badges::class)->tool('Shows the orders.');
        PHP;

    private const string FEATURES = <<<'PHP'
        Route::get('/v1/hours', Look::class)->public()->feature('hours')->tool('Shows the hours.');
        Route::get('/v1/days', Look::class)->public()->feature('days', otherwise: Look::class)->tool('Shows the days.');
        PHP;

    #[TestWith(['Badges ann', '/v1/hours, /v1/orders'], 'whom a guard refuses')]
    #[TestWith(['Badges chief', '/v1/hours, /v1/orders, /v1/refunds, /v1/reports'], 'whom each guard allows')]
    #[TestWith(['Robots ann', '/v1/hours, /v1/robots'], 'whom one route alone accepts')]
    public function testShowsTheToolsOfACaller(string $authorization, string $addresses): void
    {
        $answer = ToolSite::tools(ToolSite::app(self::PRIVATE_ROUTES), $authorization);

        self::assertSame([200, $addresses], [$answer->status, $answer->content]);
    }

    #[TestWith([''], 'nobody')]
    #[TestWith(['Bearer wrong'], 'an unknown token')]
    public function testAsksToSignInWhenOneToolIsNotPublic(string $authorization): void
    {
        $answer = ToolSite::tools(ToolSite::app(self::PRIVATE_ROUTES), $authorization);

        self::assertSame([401, 'unauthenticated'], [$answer->status, $answer->errorCode]);
    }

    #[TestWith(['local', '/v1/hours, /v1/days'], 'open')]
    #[TestWith(['production', '/v1/days'], 'closed, except the one that another action answers')]
    public function testShowsToNobodyThePublicToolsWhoseFeatureIsOpen(string $environment, string $addresses): void
    {
        $answer = ToolSite::tools(ToolSite::app(self::FEATURES, ['ENVIRONMENT' => $environment]));

        self::assertSame([200, $addresses], [$answer->status, $answer->content]);
    }

    public function testCountsAListAsARequest(): void
    {
        $app = ToolSite::app(self::PRIVATE_ROUTES, ['REQUESTS_PER_MINUTE' => '2']);

        $answers = [
            ToolSite::tools($app, 'Badges ann'),
            ToolSite::call($app, '/v1/orders', '/v1/orders'),
            ToolSite::tools($app, 'Badges ann'),
        ];

        self::assertSame([200, 204, 429], array_column($answers, 'status'));
        self::assertStringContainsString(';a=1;', $answers[0]->headers['RateLimit'] ?? '');
        self::assertStringContainsString(';a=0;', $answers[2]->headers['RateLimit'] ?? '');
    }

    #[TestWith(['Badges ann', '/v1/orders', 200], 'a tool of this caller')]
    #[TestWith(['Badges ann', '/v1/refunds', 404], 'whom the guard refuses')]
    #[TestWith(['Badges chief', '/v1/refunds', 200], 'whom the guard allows')]
    #[TestWith(['Robots ann', '/v1/orders', 404], 'whom the route does not accept')]
    #[TestWith(['', '/v1/hours', 200], 'nobody, at a public tool')]
    #[TestWith(['', '/v1/orders', 401], 'nobody, at another one')]
    public function testSaysWhetherACallerCanUseATool(string $authorization, string $tool, int $status): void
    {
        self::assertSame($status, ToolSite::used(ToolSite::app(self::PRIVATE_ROUTES), $tool, $authorization)->status);
    }

    /** The route does not look at a program, so the list must not promise it (J11). */
    public function testSeesNobodyOnAPublicRouteBehindAProgram(): void
    {
        $app = ToolSite::app(self::PUBLIC_WITH_A_GUARD);

        self::assertSame('/v1/orders', ToolSite::tools($app, 'Badges chief')->content);
        self::assertSame(404, ToolSite::used($app, '/v1/hours', 'Badges chief')->status);
    }

    #[TestWith(['/stop', 404], 'a call')]
    #[TestWith(['/use', 401], 'a tool that nobody can use')]
    public function testCountsWhatItRefuses(string $address, int $status): void
    {
        $app = ToolSite::app(self::PRIVATE_ROUTES, ['REQUESTS_PER_MINUTE' => '1']);
        $headers = ['x-tool' => '/v1/refunds'];

        $statuses = [
            ToolSite::answer($app, $address, $headers)->status,
            ToolSite::answer($app, $address, $headers)->status,
        ];

        self::assertSame([$status, 429], $statuses);
    }

    public function testSaysNothingWhenItCannotKnowWhoCalls(): void
    {
        $routes = "Route::get('/v1/orders', Look::class)->accepts(Broken::class)->tool('Shows the orders.');";

        self::assertSame(500, ToolSite::tools(ToolSite::app($routes), 'Broken ann')->status);
    }

    public function testCallsARouteWithAllItsProtections(): void
    {
        $app = ToolSite::app(self::PRIVATE_ROUTES);

        self::assertSame('forbidden', ToolSite::call($app, '/v1/refunds', '/v1/refunds')->errorCode);
    }

    public function testCallsNoOtherRouteThanTheOneOfTheTool(): void
    {
        $app = ToolSite::app(self::PRIVATE_ROUTES . "\nRoute::get('/v1/{place}', Visit::class)->accepts(Badges::class)"
            . "->tool('Visits a place.');");

        $codes = [
            ToolSite::call($app, '/v1/garden', '/v1/{place}')->errorCode,
            ToolSite::call($app, '/v1/secrets', '/v1/{place}')->errorCode,
        ];

        self::assertSame(['', 'route_not_found'], $codes);
    }

    public function testHasNoAddressForAnAiWithoutATool(): void
    {
        $app = ToolSite::app("Route::get('/v1/hours', Look::class)->public();");

        self::assertSame(404, ToolSite::tools($app)->status);
    }

    public function testLeavesTheOtherAddressesToTheRoutes(): void
    {
        self::assertSame(204, ToolSite::send(ToolSite::app(self::PRIVATE_ROUTES), '/v1/hours')->status);
    }

    public function testLendsWhatAServerOfToolsSaysOfTheProject(): void
    {
        InstalledPackage::in('orbel/directory', dirname(__DIR__, 3) . '/Composition/Package/Directory');
        $routes = "Route::get('/v1/hours', Look::class)->public()->tool('Shows the hours.');";

        $app = ToolSite::app($routes, [
            'ALLOWED_ORIGINS' => 'https://shop.example.com',
            'SERVICE_NAME' => 'shop',
        ], ['src/Shop/EntryPoints/Directory.php' => '<?php']);

        self::assertSame('shop, https://login.example.com, true', ToolSite::send($app, '/about')->content);
    }

    public function testSaysNothingOfAFailure(): void
    {
        $database = TestDatabase::empty('sqlite:');
        $app = ToolSite::app(self::FEATURES, ['DATABASE_URL' => $database->address]);
        $database->prepare('DROP TABLE feature_flags');

        $answer = ToolSite::tools($app);

        self::assertSame([500, 'internal'], [$answer->status, $answer->errorCode]);
    }
}
