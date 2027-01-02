<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Closure;
use Orbel\Persistence\Backup\Backup;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Statement\PageCursor;
use Orbel\Persistence\Statement\Statement;
use Override;
use Psr\Clock\ClockInterface;

/**
 * A database whose time is the one of the test.
 *
 * @internal
 */
final readonly class TestEngine implements Engine
{
    public function __construct(private Engine $engine, private ClockInterface $clock) {}

    #[Override]
    public function currentTime(): string
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s.v');

        return match ($this->engine->name()) {
            'postgresql' => "TIMESTAMPTZ '{$now}+00'",
            'mysql' => "TIMESTAMP '{$now}'",
            default => "'{$now}'",
        };
    }

    #[Override]
    public function withStatementLimit(int $seconds): self
    {
        $engine = $this->engine->withStatementLimit($seconds);

        return $engine === $this->engine ? $this : new self($engine, $this->clock);
    }

    #[Override]
    public function name(): string
    {
        return $this->engine->name();
    }

    #[Override]
    public function hasOneWriter(): bool
    {
        return $this->engine->hasOneWriter();
    }

    #[Override]
    public function open(): OpenConnection
    {
        return $this->engine->open();
    }

    #[Override]
    public function begin(Isolation $isolation): array
    {
        return $this->engine->begin($isolation);
    }

    #[Override]
    public function commit(): string
    {
        return $this->engine->commit();
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    #[Override]
    public function read(OpenConnection $server, Closure $work): mixed
    {
        return $this->engine->read($server, $work);
    }

    #[Override]
    public function after(string $column, string $side, PageCursor $last): Statement
    {
        return $this->engine->after($column, $side, $last);
    }

    #[Override]
    public function forUpdate(): string
    {
        return $this->engine->forUpdate();
    }

    #[Override]
    public function forUpdateSkipLocked(): string
    {
        return $this->engine->forUpdateSkipLocked();
    }

    #[Override]
    public function insertOrIgnore(string $insert): string
    {
        return $this->engine->insertOrIgnore($insert);
    }

    #[Override]
    public function unsupportedReason(OpenConnection $server): string
    {
        return $this->engine->unsupportedReason($server);
    }

    #[Override]
    public function unsafeReason(OpenConnection $server): string
    {
        return $this->engine->unsafeReason($server);
    }

    #[Override]
    public function tableNames(): string
    {
        return $this->engine->tableNames();
    }

    #[Override]
    public function canDropTables(OpenConnection $server): bool
    {
        return $this->engine->canDropTables($server);
    }

    #[Override]
    public function migrate(OpenConnection $server, Closure $work): void
    {
        $this->engine->migrate($server, $work);
    }

    #[Override]
    public function together(OpenConnection $server, Closure $work): void
    {
        $this->engine->together($server, $work);
    }

    #[Override]
    public function steps(string $migration): array
    {
        return $this->engine->steps($migration);
    }

    #[Override]
    public function backup(): Backup
    {
        return $this->engine->backup();
    }

    #[Override]
    public function isTemporary(SqlError $error): bool
    {
        return $this->engine->isTemporary($error);
    }

    #[Override]
    public function failure(SqlError $error): Failure
    {
        return $this->engine->failure($error);
    }

    #[Override]
    public function key(OpenConnection $server, SqlError $error): string
    {
        return $this->engine->key($server, $error);
    }
}
