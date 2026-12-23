<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use LogicException;
use Orbel\Database\Database;
use Orbel\Foundation\WorkerRunner;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\LosableServer;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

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

    #[RunInSeparateProcess]
    public function testADatabaseThatNoRequestUsedIsNotOpened(): void
    {
        $app = Api::with();
        $closed = static fn(): never => throw new LogicException('No route reads a table.');
        $app->container->instance(Database::class, new Database($closed));
        $this->expectOutputRegex('/No route matches/');

        new WorkerRunner($app)->run();
    }
}
