<?php

declare(strict_types=1);

namespace Orbel\Database;

use PDO;
use PDOException;

/**
 * The log of SQLite, beside its file, where the writes go so that the reads do not wait for them.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class WriteAheadLog
{
    private const int BUSY = 5;

    /**
     * SQLite refuses at once, without its own wait, some of the processes that ask for the log of a new file together:
     * they ask again.
     *
     * @param int $attempts one each millisecond
     */
    public static function start(PDO $pdo, int $attempts = 1000): void
    {
        try {
            $pdo->exec('PRAGMA journal_mode = WAL');
        } catch (PDOException $error) {
            if ($attempts === 1 || ($error->errorInfo[1] ?? null) !== self::BUSY) {
                throw $error;
            }

            usleep(1000);
            self::start($pdo, $attempts - 1);
        }
    }
}
