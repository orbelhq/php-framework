<?php

declare(strict_types=1);

namespace Orbel\Persistence\Migration;

use Closure;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\ServerCheck;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Retry;
use RuntimeException;

/** @internal */
final readonly class Migrations
{
    private const string TABLE = 'CREATE TABLE IF NOT EXISTS migrations '
        . '(name VARCHAR(255) PRIMARY KEY, steps BIGINT NOT NULL)';

    private const string BEGIN = 'INSERT INTO migrations (steps, name) VALUES (?, ?)';

    private const string CONTINUE = 'UPDATE migrations SET steps = ? WHERE name = ?';

    private const int TRIES = 5;

    private const int MAX_WAIT = 500_000;

    /** @param list<Migration> $files */
    private function __construct(private Connection $connection, private array $files) {}

    public static function of(Connection $connection, MigrationFolder $folder): self
    {
        return new self($connection, $folder->read($connection->engine));
    }

    /**
     * A table that a long request uses is waited for, then tried again: a longer wait would stop every other request.
     *
     * @param Closure(string): void $say receives the name of each file that was applied
     */
    public function run(Closure $say): void
    {
        $applied = [];
        $retry = new Retry(Failure::LockTimeout, self::TRIES, self::MAX_WAIT);
        $retry->run(function () use (&$applied): void {
            $this->applyAll(static function (string $name) use (&$applied): void {
                $applied[] = $name;
            });
        });

        // MySQL keeps the files of a try that stopped, and PostgreSQL begins them again.
        array_map($say, array_unique($applied));
    }

    public function arePending(Source $source): bool
    {
        try {
            $done = self::done($source);
        } catch (DatabaseError $error) {
            return $error->failure === Failure::MissingTable ? true : throw $error;
        }

        return $this->waiting($done) !== [];
    }

    /** @param Closure(string): void $note receives the name of each file, which a failure can still undo */
    private function applyAll(Closure $note): void
    {
        new ServerCheck($this->connection)->refuseUnsafe();
        $this->connection->migrate(fn() => $this->applyNew($note));
    }

    /** @param Closure(string): void $note */
    private function applyNew(Closure $note): void
    {
        array_map($this->connection->script(...), $this->connection->engine->steps(self::TABLE));
        $done = self::done($this->connection);

        foreach ($this->waiting($done) as $file) {
            $this->apply($file, $done[$file->name] ?? 0);
            $note($file->name);
        }
    }

    /**
     * @param array<string, int> $done
     * @return list<Migration>
     */
    private function waiting(array $done): array
    {
        $isWaiting = static fn(Migration $file): bool => count($file->steps) > ($done[$file->name] ?? 0);

        return array_values(array_filter($this->files, $isWaiting));
    }

    private function apply(Migration $file, int $done): void
    {
        foreach (array_slice($file->steps, $done) as $step) {
            $this->connection->together(fn() => $this->applyStep($file, $done, $step));
            ++$done;
        }
    }

    private function applyStep(Migration $file, int $done, string $step): void
    {
        try {
            $this->connection->script($step);
        } catch (DatabaseError $error) {
            throw $error->failure === Failure::LockTimeout ? $error : self::refusal($file, $error);
        }

        $this->connection->execute(Statement::of($done === 0 ? self::BEGIN : self::CONTINUE, [$done + 1, $file->name]));
    }

    private static function refusal(Migration $file, DatabaseError $error): RuntimeException
    {
        return new RuntimeException(
            "{$file->name}: the database refused it. Correct it, or undo by hand what is already there, "
            . 'then start migrate again: it does only what is left (L4).',
            previous: $error,
        );
    }

    /** @return array<string, int> the number of statements that were done, by file */
    private static function done(Source $source): array
    {
        $done = [];

        foreach ($source->rows(Statement::of('SELECT name, steps FROM migrations', [])) as $row) {
            $done[$row->text('name')] = $row->integer('steps');
        }

        return $done;
    }
}
