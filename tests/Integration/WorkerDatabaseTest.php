<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use LogicException;
use Orbel\Container\Container;
use Orbel\Database\Database;
use Orbel\Foundation\Application;
use Orbel\Foundation\WorkerRunner;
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
        $container = new Container();
        $container->instance(Database::class, $server->database());
        $container->make(Database::class)->select('SELECT 1');
        $server->last->isLost = true;
        $this->expectOutputRegex('/No route matches/');

        new WorkerRunner(new Application($container))->run();

        self::assertCount(1, $container->make(Database::class)->select('SELECT 1'));
    }

    #[RunInSeparateProcess]
    public function testADatabaseThatNoRequestUsedIsNotBuilt(): void
    {
        $container = new Container();
        $container->set(Database::class, static fn(): never => throw new LogicException('No route reads a table.'));
        $this->expectOutputRegex('/No route matches/');

        new WorkerRunner(new Application($container))->run();
    }
}
