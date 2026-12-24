<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Closure;
use InvalidArgumentException;
use LogicException;
use Orbel\Cache\Counter;
use Orbel\Data\Tables;
use Orbel\Database\Database;
use Orbel\Database\PdoConnection;
use Orbel\Foundation\Application;
use Orbel\Foundation\WorkerRunner;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\ArrayCounter;
use Orbel\Tests\Fixtures\SqlError;
use Orbel\Throttle\Throttle;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    public function testACounterSetAfterTheLimitThatUsesItIsRefused(): void
    {
        $app = Api::with()->throttle(60, 60);

        $this->expectExceptionObject(new LogicException(
            Counter::class . ' is in use: set it before, in bootstrap/ or first in a test.',
        ));
        $app->services([Counter::class => new ArrayCounter()]);
    }

    public function testAThrottleLimitsEveryRoute(): void
    {
        $app = Api::with();
        $app->container->instance(Counter::class, new ArrayCounter());
        $app->throttle(1, 60)->routes([Route::put('/a', static fn(): null => null)]);
        $client = new TestClient($app);

        $client->put('/a')->assertNoContent();
        $client->put('/a')->assertStatus(429);
        $client->get('/health')->assertOk();
    }

    public function testASessionThatNeverEndsStopsTheStart(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('SESSION_LIFETIME must be 1 or more, not 0.'));

        Api::with(['SESSION_LIFETIME' => '0']);
    }

    public function testAVersionIsServedOnce(): void
    {
        $this->expectException(LogicException::class);

        Api::with()->version(1)->version(1);
    }

    public function testADatabaseTimeoutBelowZeroStopsTheStart(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('DATABASE_TIMEOUT must be 0 or more, not -1.'));

        new WorkerRunner(Api::with(['DATABASE_TIMEOUT' => '-1']));
    }

    public function testAReplicaThatIsNoneOfTheDatabaseStopsTheStart(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('DATABASE_READ_URL must name');

        Api::with(['DATABASE_URL' => 'postgres://db/shop', 'DATABASE_READ_URL' => 'mysql://copy/shop']);
    }

    public function testAReplicaThatIsDownLeavesTheApiReady(): void
    {
        $down = static fn(): never => throw new SqlError('08006');
        $main = new PdoConnection(static fn(): PDO => new PDO('sqlite::memory:'), new PdoConnection($down));
        $read = static fn(Tables $tables): array => $tables->replica()->database->select('SELECT 1 AS one');
        $app = Api::of([Route::get('/reports', $read)])->services([Database::class => new Database($main)]);
        $client = new TestClient($app);

        $client->get('/ready')->assertOk();
        $client->get('/reports')->assertStatus(503);
    }

    /**
     * @param Closure(Application): Application $limit
     */
    #[DataProvider('limits')]
    public function testAnApiThatLimitsItsClientsIsReadyWhileItCounts(Closure $limit): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'orbel-full-');
        $settings = ['CACHE_PATH' => $file . '/cache', 'DATABASE_URL' => 'sqlite::memory:'];

        try {
            new TestClient(Api::with($settings))->get('/ready')->assertOk();
            new TestClient($limit(Api::with($settings)))->get('/ready')->assertStatus(503);
        } finally {
            unlink($file);
        }
    }

    /**
     * @return array<string, array{Closure(Application): Application}>
     */
    public static function limits(): array
    {
        $route = Route::post('/sign-in', static fn(): null => null);
        $group = Route::group('/admin')->use(Throttle::class)->routes([Route::group('/users')->routes([$route])]);

        return [
            'throttle()' => [static fn(Application $app): Application => $app->throttle(60, 60)],
            'the API, by its class' => [static fn(Application $app): Application => $app->use(Throttle::class)],
            'a group' => [static fn(Application $app): Application => $app->version(1, [$group])],
            'a route, by its class' => [
                static fn(Application $app): Application => $app->routes([$route->use(Throttle::class)]),
            ],
            'a route, by an object' => [static fn(Application $app): Application => $app->routes([
                $route->use($app->container->make(Throttle::class)->allowing(5, 60)),
            ])],
        ];
    }

    public function testAThrottleTakesTheCounterOfTheProject(): void
    {
        $counter = new ArrayCounter();
        $app = Api::with();
        $app->container->instance(Counter::class, $counter);
        new TestClient($app->throttle(60, 60))->get('/unknown');

        self::assertCount(1, $counter->counts);
    }
}
