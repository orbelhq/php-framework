<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use Orbel\Observability\Log;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Override;

/** @internal */
final readonly class DatabaseStore implements CacheDriver
{
    private const string ADD = 'INSERT INTO cache (content, ends_at, name) VALUES (?, ?, ?)';

    private const string REPLACE = 'UPDATE cache SET content = ?, ends_at = ? WHERE name = ?';

    /** @param Connection $connection the one of this transaction: a copy would give what was just removed */
    public function __construct(private Connection $connection, private Transaction $transaction) {}

    public static function oldRows(): OldRows
    {
        return new OldRows('cache', 'name', 'ends_at');
    }

    #[Override]
    public function read(string $name): ?string
    {
        $isAlive = "ends_at > {$this->connection->engine->currentTime()}";
        $find = Statement::of("SELECT content FROM cache WHERE name = ? AND {$isAlive}", [$name]);
        $rows = $this->ask(fn(): array => $this->connection->read($find)) ?? [];

        return $rows === [] ? null : $rows[0]->text('content');
    }

    #[Override]
    public function write(string $name, string $text, int $seconds): void
    {
        $this->change(function () use ($name, $text, $seconds): void {
            $now = $this->transaction->currentTime();
            $line = [$text, $now->modify("+{$seconds} seconds"), $name];

            if ($this->transaction->execute(self::REPLACE, ...$line) === 0) {
                $this->transaction->insertOrIgnore(self::ADD, ...$line);
            }
        });
    }

    #[Override]
    public function remove(string $name): void
    {
        $this->change(fn(): int => $this->transaction->execute('DELETE FROM cache WHERE name = ?', $name));
    }

    #[Override]
    public function takeTurn(string $name, int $seconds): ?bool
    {
        return $this->change(function () use ($name, $seconds): bool {
            $now = $this->transaction->currentTime();
            $line = ['', $now->modify("+{$seconds} seconds"), "turn:{$name}"];

            return $this->transaction->execute(self::REPLACE . ' AND ends_at <= ?', ...[...$line, $now]) === 1
                || $this->transaction->insertOrIgnore(self::ADD, ...$line);
        });
    }

    #[Override]
    public function endTurn(string $name): void
    {
        $this->remove("turn:{$name}");
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return ?T
     */
    private function change(Closure $work): mixed
    {
        return $this->ask(fn(): mixed => $this->transaction->run($work));
    }

    /**
     * @template T
     * @param Closure(): T $question
     * @return ?T null when the database refuses, or does not answer
     */
    private function ask(Closure $question): mixed
    {
        try {
            return $question();
        } catch (DatabaseError $error) {
            Log::warn('cache.failed', 'The database did not keep the cache', [
                'exception.message' => $error->getMessage(),
            ]);

            return null;
        }
    }
}
