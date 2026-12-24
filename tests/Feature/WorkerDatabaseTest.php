<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use LogicException;
use Orbel\Database\Database;
use Orbel\Foundation\WorkerRunner;
use Orbel\Routing\Route;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\CollectingLogger;
use Orbel\Tests\Fixtures\LosableServer;
use Orbel\Tests\Fixtures\ServerOnSqlite;
use Orbel\Tests\Fixtures\SqlError;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The runner reads the request from the globals of PHP, so the test has its own process.
 */
final class WorkerDatabaseTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testTheDatabaseIsCheckedBeforeARequest(): void
    {
        $server = new LosableServer(':memory:');
        $database = $server->database();
        $database->select('SELECT 1');
        $server->last->isLost = true;
        $app = Api::with();
        $app->container->instance(Database::class, $database);
        $this->expectOutputRegex('/No route matches/');

        new WorkerRunner($app)->run();

        self::assertCount(1, $database->select('SELECT 1'));
    }

    /**
     * PHP-FPM and `orbel serve` run each request without the worker of FrankenPHP.
     */
    #[RunInSeparateProcess]
    public function testARequestHasItsLimitOfTimeWithoutAWorkerToo(): void
    {
        $server = new ServerOnSqlite('pgsql', 'app');
        $app = Api::with(['DATABASE_TIMEOUT' => '7']);
        $app->container->instance(Database::class, new Database($server));
        $app->routes([Route::get('/{path}', static fn(Database $database): array => $database->select('SELECT 1'))]);
        $_SERVER = [...$_SERVER, 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/rows', 'SERVER_PROTOCOL' => 'HTTP/1.1'];
        $this->expectOutputString('{"data":[{"1":1}]}');

        new WorkerRunner($app)->run();

        self::assertSame(['SET statement_timeout = 7000'], $server->scripts);
    }

    #[RunInSeparateProcess]
    public function testADatabaseThatNoRequestUsedIsNotOpened(): void
    {
        $app = Api::with();
        $closed = static fn(): never => throw new LogicException('No route reads a table.');
        $app->container->instance(Database::class, new Database($closed));
        $this->expectOutputRegex('/No route matches/');

        new WorkerRunner($app)->run();
    }

    /**
     * The connection that checks the table of the keys, at the start, then serves the requests.
     */
    #[RunInSeparateProcess]
    public function testTheConnectionOfTheStartHasTheLimitOfTheRequests(): void
    {
        $app = Api::of([Route::post('/pay', static fn(): null => null)->idempotent()], ['DATABASE_TIMEOUT' => '7']);
        $waits = [];
        $app->container->instance(Database::class, new Database(static function () use (&$waits): never {
            $waits[] = ini_get('mysqlnd.net_read_timeout');

            throw new SqlError('08006');
        }));

        new WorkerRunner($app)->serve(static fn(): null => null, static fn(): null => null);

        self::assertSame('12', $waits[0] ?? null);
    }

    #[RunInSeparateProcess]
    public function testAWorkerStartsWhileTheDatabaseOfItsKeysIsDown(): void
    {
        $logger = new CollectingLogger();
        $app = Api::of([Route::post('/pay', static fn(): null => null)->idempotent()]);
        $app->container->instance(LoggerInterface::class, $logger);
        $down = static fn(): never => throw new SqlError('08006');
        $app->container->instance(Database::class, new Database($down));

        new WorkerRunner($app)->serve(static fn(): null => null, static fn(): null => null);

        self::assertSame(['error The idempotency keys could not be checked: {message}'], $logger->lines);
    }
}
