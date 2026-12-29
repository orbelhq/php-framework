<?php

declare(strict_types=1);

namespace Orbel\Persistence\Migration;

use Closure;
use Orbel\Persistence\Connection;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Retry;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement;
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

    /** @param list<MigrationFolder> $folders */
    public static function of(Connection $connection, array $folders): self
    {
        $files = array_map(static fn(MigrationFolder $one): array => $one->read($connection->engine), $folders);

        return new self($connection, array_merge(...$files));
    }

    /**
     * A table that a long request uses is waited for, then tried again: a longer wait would stop every other request.
     *
     * @param Closure(string): void $say receives the name of each file that was applied
     */
    public function run(Closure $say): void
    {
        array_map($say, new Retry(Failure::LockTimeout, self::TRIES, self::MAX_WAIT)->run($this->applyAll(...)));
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

    /** @return list<string> */
    private function applyAll(): array
    {
        $this->connection->refuseUnsafeServer();

        $applied = [];
        $this->connection->migrate(function () use (&$applied): void {
            $applied = $this->applyNew();
        });

        return $applied;
    }

    /** @return list<string> */
    private function applyNew(): array
    {
        $this->connection->script(self::TABLE);
        $done = self::done($this->connection);
        $new = $this->waiting($done);

        foreach ($new as $file) {
            $this->apply($file, $done[$file->name] ?? 0);
        }

        return array_column($new, 'name');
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
            $this->applyStep($file, $done, $step);
            ++$done;
            $this->connection->execute(Statement::of($done === 1 ? self::BEGIN : self::CONTINUE, [$done, $file->name]));
        }
    }

    private function applyStep(Migration $file, int $done, string $step): void
    {
        try {
            $this->connection->script($step);
        } catch (DatabaseError $error) {
            throw $error->failure === Failure::LockTimeout ? $error : self::refusal($file, $done, $error);
        }
    }

    private static function refusal(Migration $file, int $done, DatabaseError $error): RuntimeException
    {
        $cause = $error->getPrevious()?->getMessage();
        $state = $done === 0
            ? 'None of its statements is recorded as done.'
            : "Its first {$done} statements stay applied: correct the next one.";

        return new RuntimeException(
            "{$file->name}: {$cause}. {$state} Correct it, then start migrate again (L4).",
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
