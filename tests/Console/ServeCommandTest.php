<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use LogicException;
use Orbel\Config\Settings;
use Orbel\Console\ServeCommand;
use Orbel\Persistence\DatabaseCheck;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ServeCommandTest extends TestCase
{
    public function testShowsTheFileThatAProjectMisses(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $check = new DatabaseCheck($base->connection, Migrations::of($base->connection, TestDatabase::folder()));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            '/nowhere/public/index.php does not exist. Create it with these lines:'
                . "\n\n" . trim((string) file_get_contents(__DIR__ . '/../Witness/public/index.php')),
        );

        new ServeCommand(new Settings([]), $check, '/nowhere/public')->run([], static function (): void {});
    }

    public function testSaysWhichProgramServes(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $check = new DatabaseCheck($base->connection, Migrations::of($base->connection, TestDatabase::folder()));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Run this command with frankenphp php-cli');

        new ServeCommand(new Settings([]), $check, __DIR__ . '/../Witness/public')
            ->run([], static function (): void {});
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStopsWhenTheDatabaseRefusesItsAddress(string $server): void
    {
        $base = TestDatabase::refused($server);
        $check = new DatabaseCheck($base->connection, Migrations::of($base->connection, TestDatabase::folder()));

        $this->expectException(DatabaseError::class);

        new ServeCommand(new Settings([]), $check, __DIR__ . '/../Witness/public')
            ->run([], static function (): void {});
    }
}
