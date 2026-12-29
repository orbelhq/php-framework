<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use LogicException;
use Orbel\Config\Settings;
use Orbel\Console\ServeCommand;
use Orbel\Persistence\DatabaseCheck;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;

final class ServeCommandTest extends TestCase
{
    public function testShowsTheFileThatAProjectMisses(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $check = new DatabaseCheck($base->connection, Migrations::of($base->connection, TestDatabase::folders()));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            '/nowhere/public/index.php does not exist. Create it with these lines:'
                . "\n\n" . trim((string) file_get_contents(__DIR__ . '/../Witness/public/index.php')),
        );

        new ServeCommand(new Settings([]), $check, '/nowhere/public')->run([], static function (): void {});
    }
}
