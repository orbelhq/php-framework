<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use Orbel\Persistence\Backup\SqliteBackup;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SqliteBackupTest extends TestCase
{
    private string $copy = '';

    #[Override]
    protected function setUp(): void
    {
        $this->copy = sys_get_temp_dir() . '/copy_' . bin2hex(random_bytes(6)) . '.db';
    }

    public function testRefusesAFileThatIsNotADatabase(): void
    {
        file_put_contents($this->copy, str_repeat('a holiday photo ', 100));

        $this->expectExceptionObject(new RuntimeException("{$this->copy} is damaged. Use another copy (G6)."));

        new SqliteBackup('/nowhere/app.db')->check($this->copy);
    }

    /** SQLite finds nothing wrong in it. */
    public function testRefusesACopyWithAnotherTextInItsLines(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $sql = "INSERT INTO feature_flags (name, state, changed_at) VALUES ('preview', 'on', '2026-12-29 10:00:00')";
        $base->transaction->run(static fn(): int => $base->transaction->execute($sql));
        $backup = $base->connection->engine->backup();
        $backup->save($this->copy);
        file_put_contents($this->copy, str_replace('preview', 'weiverp', (string) file_get_contents($this->copy)));

        $this->expectExceptionObject(new RuntimeException("{$this->copy} is damaged. Use another copy (G6)."));

        $backup->check($this->copy);
    }

    public function testRefusesADatabaseThatLeftItsJournal(): void
    {
        $journal = "{$this->copy}-wal";
        file_put_contents($journal, 'the last changes');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("{$journal} is already there.");

        new SqliteBackup($this->copy)->restore('nowhere.db');
    }

    public function testSaysThatItCannotWriteTheDatabase(): void
    {
        TestDatabase::withCrates('sqlite:')->connection->engine->backup()->save($this->copy);
        set_error_handler(static fn(): bool => true, E_WARNING);
        $this->expectExceptionObject(new RuntimeException('/nowhere/app.db cannot be written.'));

        try {
            new SqliteBackup('/nowhere/app.db')->restore($this->copy);
        } finally {
            restore_error_handler();
        }
    }
}
