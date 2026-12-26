<?php

declare(strict_types=1);

namespace Orbel\Database;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\OpenFile;
use PDO;
use PDOException;

/**
 * The turns of the writes in a file of SQLite, for every process and every worker of the machine that opens it.
 *
 * The lock of SQLite keeps no order: a write that waits for it sleeps, for up to 100 ms, while others take it again and
 * again. So the writes first wait for the lock of another file, `<database>-turn`, where the kernel wakes them. The one
 * that has it is alone to ask SQLite, and gives it to the next one as soon as its transaction is open.
 *
 * The lock of SQLite still guards the data. A process that dies frees both, and a program that writes without Orbel
 * only passes out of turn.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Turns
{
    private const int BUSY = 5;

    private const int NANOSECONDS = 1_000_000;

    private function __construct(private OpenFile $queue, private Bell $bell) {}

    /**
     * The turns of the file that the connection has open; null for a database in memory, which it has alone.
     */
    public static function of(PDO $pdo): ?self
    {
        $file = self::file($pdo);

        if ($file === '') {
            return null;
        }

        $path = Companion::path($file, '-turn', self::create(...));
        $queue = Files::attempt(static fn() => fopen($path, 'r+'), sprintf('open "%s"', $path));

        return new self(new OpenFile($queue), Bell::of($file));
    }

    /**
     * The file that the connection has open, as `DATABASE_URL` names it: no row of the database has a part in it.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_component
     */
    private static function file(PDO $pdo): string
    {
        return self::answer($pdo, 'SELECT file FROM pragma_database_list WHERE name = \'main\'');
    }

    /**
     * Whether this process created the file: another one may do it at the same time.
     *
     * @throws FilesystemException when nobody can
     */
    private static function create(string $path): bool
    {
        try {
            Files::create($path, '');

            return true;
        } catch (FilesystemException $error) {
            return file_exists($path) ? false : throw $error;
        }
    }

    /**
     * Opens a transaction that writes, once those that came before have opened theirs.
     *
     * The time to wait is the one of the connection, counted from now. The writes behind this one came later: each has
     * waited less, and gives up in its turn, so none waits much longer than its own time.
     *
     * @throws PDOException that SQLite is busy, when the time is over
     */
    public function begin(PDO $pdo): void
    {
        $timeout = (int) self::answer($pdo, 'PRAGMA busy_timeout');
        $end = hrtime(true) + $timeout * self::NANOSECONDS;
        $this->queue->lock(LOCK_EX);

        try {
            $pdo->exec('PRAGMA busy_timeout = 0');

            while (!self::begins($pdo, $end)) {
                $this->bell->wait();
            }
        } finally {
            $pdo->exec(sprintf('PRAGMA busy_timeout = %d', $timeout));
            $this->queue->lock(LOCK_UN);
        }
    }

    /**
     * Tells the next write that the transaction ended.
     */
    public function next(): void
    {
        $this->bell->ring();
    }

    /**
     * Whether the transaction is open; false while another one writes.
     */
    private static function begins(PDO $pdo, int $end): bool
    {
        try {
            $pdo->exec('BEGIN IMMEDIATE');

            return true;
        } catch (PDOException $error) {
            return ($error->errorInfo[1] ?? null) === self::BUSY && hrtime(true) < $end ? false : throw $error;
        }
    }

    /**
     * The only value that a question to SQLite gives.
     */
    private static function answer(PDO $pdo, string $question): string
    {
        $answer = $pdo->query($question);
        $value = $answer === false ? '' : $answer->fetchColumn();

        return is_scalar($value) ? (string) $value : '';
    }
}
