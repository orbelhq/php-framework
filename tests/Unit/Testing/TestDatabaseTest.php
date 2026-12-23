<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Testing;

use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Testing\TestDatabase;
use Orbel\Tests\Fixtures\ServerOnSqlite;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TestDatabaseTest extends TestCase
{
    #[TestWith(['pgsql', 'DROP SCHEMA "public" CASCADE; CREATE SCHEMA "public"'])]
    #[TestWith(['mysql', 'DROP DATABASE `app_test`; CREATE DATABASE `app_test`; USE `app_test`'])]
    public function testTheDatabaseOfTheTestsIsMadeNew(string $driver, string $script): void
    {
        $server = new ServerOnSqlite($driver, 'app_test');

        TestDatabase::renew(new Database($server));

        self::assertSame([$script], $server->scripts);
    }

    #[TestWith(['pgsql'])]
    #[TestWith(['mysql'])]
    public function testAnotherDatabaseThanTheOneOfTheTestsKeepsItsRows(string $driver): void
    {
        $server = new ServerOnSqlite($driver, 'app');

        try {
            TestDatabase::renew(new Database($server));
            self::fail('The tables of the running API would be erased.');
        } catch (DatabaseException $error) {
            self::assertSame(
                'The tests erase their database, whose name ends with "_test": "app" is another one.',
                $error->getMessage(),
            );
        }

        self::assertSame([], $server->scripts);
    }
}
