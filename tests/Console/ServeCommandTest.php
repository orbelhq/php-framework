<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use LogicException;
use Orbel\Config\Settings;
use Orbel\Console\ServeCommand;
use Orbel\Persistence\DatabaseError;
use Orbel\Security\ChosenSessionStore;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ServeCommandTest extends TestCase
{
    public function testShowsTheFileThatAProjectMisses(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $check = $base->check();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            '/nowhere/public/index.php does not exist. Create it with these lines:'
                . "\n\n" . trim((string) file_get_contents(__DIR__ . '/../Witness/public/index.php')),
        );

        new ServeCommand(new Settings([]), $check, '/nowhere/public', null)->run([], static function (): void {});
    }

    public function testSaysWhichProgramServes(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $check = $base->check();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Run this command with frankenphp php-cli');

        new ServeCommand(new Settings([]), $check, __DIR__ . '/../Witness/public', null)
            ->run([], static function (): void {});
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStopsWhenTheDatabaseRefusesItsAddress(string $server): void
    {
        $base = TestDatabase::refused($server);
        $check = $base->check();

        $this->expectException(DatabaseError::class);

        new ServeCommand(new Settings([]), $check, __DIR__ . '/../Witness/public', null)
            ->run([], static function (): void {});
    }

    public function testStopsWhenTheSessionsMovedWithoutTheWordMigrate(): void
    {
        $base = TestDatabase::empty('sqlite:');
        $site = new WitnessSite('request-order', $base);
        $base->prepare('DELETE FROM session_store');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Run: orbel migrate');

        $site->command('serve');
    }

    public function testStartsBeforeTheTableOfTheSessionsExists(): void
    {
        $base = TestDatabase::empty('sqlite:');

        $check = $base->check();
        $store = new ChosenSessionStore($base->transaction, $base->readSide, 'database');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Run this command with frankenphp php-cli');

        new ServeCommand(new Settings([]), $check, __DIR__ . '/../Witness/public', $store)
            ->run([], static function (): void {});
    }
}
