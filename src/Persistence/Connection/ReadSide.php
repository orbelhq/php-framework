<?php

declare(strict_types=1);

namespace Orbel\Persistence\Connection;

use Closure;
use InvalidArgumentException;
use LogicException;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Override;

/** @internal */
final class ReadSide implements Source
{
    /** The texts, the names between quotes and the comments: a word in them changes nothing. */
    private const string TEXTS = '#\'[^\']*\'|"[^"]*"|`[^`]*`|--[^\n]*|/\*.*?\*/#s';

    private const string READS = '/\A[\s(]*(?:SELECT|WITH)\b/i';

    private const string WRITES = '/\b(?:INSERT|INTO|UPDATE|DELETE|MERGE|REPLACE\s+INTO'
        . '|CREATE|ALTER|DROP|TRUNCATE|CALL)\b/i';

    private Connection $connection;

    private ?Transaction $moment = null;

    public function __construct(
        private readonly Connection $main,
        private readonly Connection $copy,
        private readonly Transaction $action,
    ) {
        [$copyType, $mainType] = [$copy->engine->name(), $main->engine->name()];

        if ($copyType !== $mainType) {
            throw new InvalidArgumentException(
                "DATABASE_REPLICA_URL is {$copyType} and DATABASE_URL is {$mainType}. A copy has the same type (D17).",
            );
        }

        $this->connection = $main;
    }

    #[Override]
    public function rows(Statement $statement): array
    {
        // An action reads on the connection that writes: a second one for each would block them all when they are many.
        // Elsewhere the database refuses a change, but MySQL lets a read allow the next one (D2).
        if (self::writes((string) preg_replace(self::TEXTS, '', $statement->sql))) {
            throw new LogicException(
                "A read changes nothing: \"{$statement->sql}\". Change a thing through its repository (D2).",
            );
        }

        return match (true) {
            $this->action->isOpen => $this->action->rows($statement),
            $this->moment !== null => $this->moment->rows($statement),
            default => $this->connection->read($statement),
        };
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function withStatementLimit(int $seconds, Closure $work): mixed
    {
        $onBoth = fn(): mixed => $this->copy->withStatementLimit($seconds, $work);

        return $this->copy === $this->main ? $onBoth() : $this->main->withStatementLimit($seconds, $onBoth);
    }

    public function close(): void
    {
        $this->main->close();
        $this->copy->close();
    }

    /** For a request that stops in the middle of a statement. */
    public function stopWaiting(): void
    {
        $this->main->stopWaiting();
        $this->copy->stopWaiting();
    }

    /**
     * The copy is a little late.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function fromReplica(Closure $work): mixed
    {
        $this->connection = $this->copy;

        try {
            return $work();
        } catch (DatabaseError $error) {
            $isCopy = $this->copy !== $this->main;

            throw $isCopy && $error->failure === Failure::ConnectionLost ? self::unavailable($error) : $error;
        } finally {
            $this->connection = $this->main;
        }
    }

    private static function writes(string $sql): bool
    {
        return preg_match(self::READS, $sql) !== 1 || preg_match(self::WRITES, $sql) === 1;
    }

    /** Nothing is read again on the main database: it would receive all the heavy reads at once (D17). */
    private static function unavailable(DatabaseError $error): ReplicaUnavailable
    {
        return new ReplicaUnavailable('The copy of DATABASE_REPLICA_URL does not answer.', previous: $error);
    }

    public function isOfTheCopy(): bool
    {
        return $this->connection !== $this->main;
    }

    public function isOfOneMoment(): bool
    {
        return $this->moment !== null;
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function repeatableRead(Closure $work): mixed
    {
        $this->moment = new Transaction($this->connection);

        try {
            return $this->moment->run($work, Isolation::RepeatableRead);
        } finally {
            $this->moment = null;
        }
    }
}
