<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use Override;
use PDO;
use PDOException;

/**
 * The connection of a `Database`, opened by its first statement. A worker serves requests for days with the same one,
 * which the server may close meanwhile: after `recheck()`, the next statement first asks whether the connection still
 * answers and takes the writes, and opens another one if not. No statement ever runs twice.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class PdoConnection implements Connection
{
    /**
     * A frozen server of MySQL accepts a connection and answers nothing, and the driver would wait for a day: it gives
     * up on a read these seconds after the limit of a statement, which the server itself applies first.
     */
    private const int GRACE = 5;

    /** The time of the driver, a day, for a connection without a limit. */
    private const int NO_LIMIT = 86_400;

    /** The nanoseconds between two tries to leave a server that only reads. */
    private const int PAUSE = 1_000_000_000;

    private ?PDO $pdo = null;

    /** The time of the next try, on the clock of `hrtime()`. */
    private int $nextTry = 0;

    private bool $mustBeChecked = false;

    /** How long a statement may run, in seconds; 0 for the limit of the database itself, if it has one. */
    private int $limit = 0;

    /** Whether the last connection was lost, or could not open: the server may be frozen. */
    private bool $isDoubtful = false;

    /** Whether the open connection has the limit. */
    private bool $isLimited = true;

    /**
     * @param Closure(): PDO $connect
     * @param self|null $replica checked and limited with this one; null when the project has none
     * @param bool $isReplica whether its server may refuse the writes
     */
    public function __construct(
        private readonly Closure $connect,
        private readonly ?self $replica = null,
        private readonly bool $isReplica = false,
    ) {}

    /**
     * The connection to a replica. The server refuses the writes of its session too: a replica of MySQL may take them.
     *
     * @param Closure(): PDO $connect
     */
    public static function readOnly(Closure $connect): self
    {
        return new self(static function () use ($connect): PDO {
            $pdo = $connect();
            $isMysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === Dialect::Mysql->value;
            $pdo->exec($isMysql ? 'SET SESSION TRANSACTION READ ONLY' : 'SET default_transaction_read_only = on');

            return $pdo;
        }, isReplica: true);
    }

    #[Override]
    public function recheck(): void
    {
        $this->mustBeChecked = true;
        $this->replica?->recheck();
    }

    /**
     * The connections opened after this one have the limit too.
     */
    #[Override]
    public function limit(int $seconds): void
    {
        $this->isLimited = $this->isLimited && $seconds === $this->limit;
        $this->limit = $seconds;
        $this->replica?->limit($seconds);
    }

    #[Override]
    public function writable(): PDO
    {
        return $this->pdo();
    }

    /**
     * A request starts without a transaction: a connection to check, which may be lost, has none left.
     */
    #[Override]
    public function inTransaction(): bool
    {
        return !$this->mustBeChecked && ($this->pdo?->inTransaction() ?? false);
    }

    #[Override]
    public function replica(): Connection
    {
        return new ReplicaConnection($this, $this->replica ?? $this);
    }

    #[Override]
    public function pdo(): PDO
    {
        if ($this->mustBeChecked && $this->pdo !== null) {
            $this->check($this->pdo);
        }

        $this->mustBeChecked = false;
        $pdo = $this->pdo ??= $this->open();

        if (!$this->isLimited) {
            $this->setLimit($pdo);
        }

        return $pdo;
    }

    private function check(PDO $pdo): void
    {
        try {
            $this->pdo = $this->serves($pdo) ? $pdo : $this->successor($pdo);
        } catch (PDOException) {
            $this->pdo = null;
            $this->isDoubtful = true;
        }
    }

    /**
     * A main server that takes no write any more gave its place to another one, which a new connection finds. The one
     * that only reads is kept until then, and the next one is tried a second later.
     */
    private function successor(PDO $reader): PDO
    {
        if (hrtime(true) < $this->nextTry) {
            return $reader;
        }

        $this->isDoubtful = true;

        try {
            return $this->open();
        } catch (PDOException) {
            return $reader;
        } finally {
            $this->nextTry = hrtime(true) + self::PAUSE;
        }
    }

    private function serves(PDO $pdo): bool
    {
        return $this->isReplica ? $pdo->query('SELECT 1') !== false : self::takesWrites($pdo);
    }

    /**
     * Whether the server takes writes now. One that Orbel does not know has only to answer.
     */
    public static function takesWrites(PDO $pdo): bool
    {
        $answer = $pdo->query(self::dialect($pdo)?->writableQuery() ?? 'SELECT 1');

        return $answer !== false && (int) $answer->fetchColumn() === 1;
    }

    private static function dialect(PDO $pdo): ?Dialect
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        return is_string($driver) ? Dialect::tryFrom($driver) : null;
    }

    /**
     * The driver of MySQL waits as long for a new connection as for a statement. After a failure, a first connection
     * that waits little finds out whether the server answers: a frozen one holds each request for seconds.
     */
    private function open(): PDO
    {
        if ($this->isDoubtful) {
            $this->connectWaiting(self::GRACE);
        }

        $this->isDoubtful = true;
        $pdo = $this->connectWaiting($this->limit === 0 ? self::NO_LIMIT : $this->limit + self::GRACE);
        $this->isDoubtful = false;
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->isLimited = $this->limit === 0;

        return $pdo;
    }

    /**
     * The setting is then put back, for the connections that the project opens itself.
     *
     * @param int $seconds how long a read of the connection waits; the driver of MySQL alone has it
     */
    private function connectWaiting(int $seconds): PDO
    {
        $before = ini_set('mysqlnd.net_read_timeout', (string) $seconds);

        try {
            return ($this->connect)();
        } finally {
            ini_set('mysqlnd.net_read_timeout', (string) $before);
        }
    }

    private function setLimit(PDO $pdo): void
    {
        $sql = self::dialect($pdo)?->limit($this->limit);

        if ($sql !== null) {
            $pdo->exec($sql);
        }

        $this->isLimited = true;
    }
}
