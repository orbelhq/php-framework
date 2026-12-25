<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\MigrationLock;
use Orbel\Tests\Contracts\MigratorContract;
use Orbel\Tests\Fixtures\Processes;
use Override;

final class MigratorServerTest extends MigratorContract
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open((string) getenv('DATABASE_URL'), '');
    }

    public function testAFileThatWaitsForATableFailsInsteadOfBlockingTheApi(): void
    {
        $this->migrator->migrate();
        $this->database->run('INSERT INTO notes (title) VALUES (?)', ['first']);
        $this->write('0002_add_body', 'ALTER TABLE notes ADD COLUMN body VARCHAR(20);');
        $startedAt = microtime(true);

        $message = self::open()->transaction(function (Database $other): string {
            $other->select('SELECT * FROM notes');

            return $this->failure();
        });

        self::assertStringStartsWith('Migration "0002_add_body.sql" failed: ', $message);
        self::assertEqualsWithDelta(5, microtime(true) - $startedAt, 2);
        self::assertSame(['0002_add_body.sql'], $this->migrator->migrate());
    }

    private function failure(): string
    {
        try {
            $this->migrator->migrate();
        } catch (DatabaseException $error) {
            return $error->getMessage();
        }

        return '';
    }

    public function testASecondProcessGivesUpAfterItsWait(): void
    {
        $this->expectExceptionObject(
            new DatabaseException('Another process has been applying the migrations for too long.'),
        );

        new MigrationLock($this->database)->hold(
            static fn(): bool => new MigrationLock(self::open(), 1)->hold(static fn(): bool => true),
        );
    }

    /**
     * One process applies the files. The pause gives the others the time to wait for it before it makes the index.
     */
    public function testTheProcessesThatWaitDoNotStopAnIndexMadeOutsideATransaction(): void
    {
        $this->write('0002_pause', $this->database->driver() === 'pgsql' ? 'SELECT pg_sleep(1);' : 'DO SLEEP(1);');
        $this->write('0003_index', "-- orbel:no-transaction\n{$this->indexAlone()}");
        $code = 'require $argv[1] . "/vendor/autoload.php";'
            . '$database = Orbel\Database\Database::open($argv[2], "");'
            . '(new Orbel\Database\Migrator($database, $argv[3]))->migrate();';
        $command = [PHP_BINARY, '-r', $code, dirname(__DIR__), (string) getenv('DATABASE_URL'), $this->folder];

        self::assertSame([0, 0, 0, 0, 0], Processes::exits($command, 5));
        self::assertSame([], $this->migrator->migrate());
    }

    public function testTheSessionHasItsSettingsBack(): void
    {
        $setting = $this->database->driver() === 'pgsql'
            ? "SELECT current_setting('lock_timeout') || current_setting('statement_timeout') AS wait"
            : 'SELECT @@SESSION.lock_wait_timeout AS wait';
        $before = $this->database->select($setting);
        $this->migrator->migrate();

        self::assertSame($before, $this->database->select($setting));
    }
}
