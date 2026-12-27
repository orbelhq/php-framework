<?php

declare(strict_types=1);

namespace Orbel\Database;

use Override;
use PDO;
use PDOStatement;

/**
 * MySQL, and each connection that the project opens itself on another server. {@see SqliteDriver} adds the turns.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class PdoDriver implements Driver
{
    public function __construct(private PDO $pdo)
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * The driver of an open connection.
     */
    public static function of(PDO $pdo): Driver
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === Dialect::Sqlite->value
            ? new SqliteDriver($pdo)
            : new self($pdo);
    }

    #[Override]
    public function name(): string
    {
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        return is_string($driver) ? $driver : '';
    }

    #[Override]
    public function select(string $sql, array $values): array
    {
        /** @var list<array<string, mixed>> */
        return $this->execute($sql, $values)->fetchAll(PDO::FETCH_ASSOC);
    }

    #[Override]
    public function run(string $sql, array $values): int
    {
        return $this->execute($sql, $values)->rowCount();
    }

    #[Override]
    public function runScript(string $sql): void
    {
        $this->pdo->exec($sql);
    }

    #[Override]
    public function number(string $sql): int
    {
        $answer = $this->pdo->query($sql);

        return $answer === false ? 0 : (int) $answer->fetchColumn();
    }

    #[Override]
    public function lastId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    #[Override]
    public function begin(): void
    {
        $this->pdo->beginTransaction();
    }

    /**
     * MySQL commits by itself on `CREATE`, `ALTER` and `DROP`: there is then no transaction left to commit.
     */
    #[Override]
    public function commit(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->commit();
        }
    }

    #[Override]
    public function rollBack(): void
    {
        $this->pdo->rollBack();
    }

    #[Override]
    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /**
     * How long PDO waits is set when it connects, and for MySQL alone: see {@see CheckedConnection}.
     */
    #[Override]
    public function limit(int $seconds, int $wait): void
    {
        $sql = Dialect::tryFrom($this->name())?->limit($seconds);

        if ($sql !== null) {
            $this->pdo->exec($sql);
        }
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private function execute(string $sql, array $values): PDOStatement
    {
        [$sql, $values] = $this->name() === Dialect::Mysql->value
            ? NamedValues::numbered($sql, $values)
            : [$sql, $values];
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);

        return $statement;
    }
}
