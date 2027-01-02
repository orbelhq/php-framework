<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use Orbel\Persistence\Engine\PdoConnection;
use Orbel\Persistence\Engine\ScalarQuery;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Engine\Sqlite;
use Orbel\Persistence\Statement\Statement;
use Override;
use PDO;
use Pdo\Sqlite as Driver;
use RuntimeException;

/** @internal */
final readonly class SqliteBackup implements Backup
{
    public function __construct(private string $file) {}

    #[Override]
    public function extension(): string
    {
        return 'db';
    }

    #[Override]
    public function save(string $copy): void
    {
        new Sqlite($this->file, 'DATABASE_URL')->open()->query(Statement::of('VACUUM INTO ?', [$copy]));
        Checksum::append($copy);
    }

    #[Override]
    public function check(string $copy): void
    {
        Checksum::check($copy);

        if (!self::isWhole($copy)) {
            throw new RuntimeException("{$copy} is damaged. Use another copy (G6).");
        }
    }

    #[Override]
    public function restore(string $copy): void
    {
        foreach ([$this->file, "{$this->file}-wal"] as $file) {
            if (file_exists($file)) {
                throw new RuntimeException(
                    "{$file} is already there. Stop the program, move the database away, then start again (G6).",
                );
            }
        }

        $folder = dirname($this->file);

        if (!is_dir($folder) && !mkdir($folder, recursive: true) && !is_dir($folder)) {
            throw new RuntimeException("The folder {$folder} cannot be created.");
        }

        // The database appears whole or not at all.
        if (!Checksum::copyContent($copy, "{$this->file}.part") || !rename("{$this->file}.part", $this->file)) {
            throw new RuntimeException("{$this->file} cannot be written.");
        }
    }

    private static function isWhole(string $copy): bool
    {
        try {
            $options = [Driver::ATTR_OPEN_FLAGS => Driver::OPEN_READONLY];
            $server = PdoConnection::open(static fn(): PDO => new PDO("sqlite:{$copy}", options: $options));
            $isIntact = ScalarQuery::value($server, 'PRAGMA integrity_check') === 'ok';

            // SQLite reads an empty file as a good database without tables.
            return $isIntact && ScalarQuery::value($server, 'SELECT count(*) FROM sqlite_master') !== '0';
        } catch (SqlError) {
            return false;
        }
    }
}
