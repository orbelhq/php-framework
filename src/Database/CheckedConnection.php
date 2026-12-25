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
final class CheckedConnection implements Connection
{
    /**
     * A frozen server accepts a connection and answers nothing: the driver gives up these seconds after the limit of a
     * statement, which the server itself applies first.
     */
    private const int GRACE = 5;

    /** How long the driver waits without a limit: a day. */
    private const int NO_LIMIT = 86_400;

    /** The nanoseconds between two tries to leave a server that only reads. */
    private const int PAUSE = 1_000_000_000;

    private ?Driver $driver = null;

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
     * @param (Closure(int): (PDO|Driver)) $connect how to open a connection, which waits these seconds for an answer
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
     * @param Closure(int): (PDO|Driver) $connect
     */
    public static function readOnly(Closure $connect): self
    {
        return new self($connect, isReplica: true);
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
    public function writable(): Driver
    {
        return $this->driver();
    }

    /**
     * A request starts without a transaction: a connection to check, which may be lost, has none left.
     */
    #[Override]
    public function inTransaction(): bool
    {
        return !$this->mustBeChecked && ($this->driver?->inTransaction() ?? false);
    }

    #[Override]
    public function replica(): Connection
    {
        return new ReplicaConnection($this, $this->replica ?? $this);
    }

    #[Override]
    public function driver(): Driver
    {
        if ($this->mustBeChecked && $this->driver !== null) {
            $this->check($this->driver);
        }

        $this->mustBeChecked = false;
        $driver = $this->driver ??= $this->open();

        if (!$this->isLimited) {
            $this->setLimit($driver);
        }

        return $driver;
    }

    private function check(Driver $driver): void
    {
        try {
            $this->driver = $this->serves($driver) ? $driver : $this->successor($driver);
        } catch (PDOException) {
            $this->driver = null;
            $this->isDoubtful = true;
        }
    }

    /**
     * A main server that takes no write any more gave its place to another one, which a new connection finds. The one
     * that only reads is kept until then, and the next one is tried a second later.
     */
    private function successor(Driver $reader): Driver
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

    private function serves(Driver $driver): bool
    {
        return $this->isReplica ? $driver->number('SELECT 1') === 1 : self::takesWrites($driver);
    }

    /**
     * Whether the server takes writes now. One that Orbel does not know has only to answer.
     */
    public static function takesWrites(Driver $driver): bool
    {
        return $driver->number(Dialect::tryFrom($driver->name())?->writableQuery() ?? 'SELECT 1') === 1;
    }

    /**
     * The driver of MySQL waits as long for a new connection as for a statement. After a failure, a first connection
     * that waits little finds out whether the server answers: a frozen one holds each request for seconds.
     */
    private function open(): Driver
    {
        if ($this->isDoubtful) {
            $this->connectWaiting(self::GRACE);
        }

        $this->isDoubtful = true;
        $driver = $this->connectWaiting($this->patience());

        if ($this->isReplica) {
            $isMysql = $driver->name() === Dialect::Mysql->value;
            $driver->runScript(
                $isMysql ? 'SET SESSION TRANSACTION READ ONLY' : 'SET default_transaction_read_only = on',
            );
        }

        $this->isDoubtful = false;
        $this->isLimited = $this->limit === 0;

        return $driver;
    }

    /**
     * How long the driver waits for an answer, in seconds.
     */
    private function patience(): int
    {
        return $this->limit === 0 ? self::NO_LIMIT : $this->limit + self::GRACE;
    }

    /**
     * MySQL reads the time in a setting of PHP, which is then put back for the connections that the project opens
     * itself.
     */
    private function connectWaiting(int $seconds): Driver
    {
        $before = ini_set('mysqlnd.net_read_timeout', (string) $seconds);

        try {
            $opened = ($this->connect)($seconds);

            return $opened instanceof PDO ? new PdoDriver($opened) : $opened;
        } finally {
            ini_set('mysqlnd.net_read_timeout', (string) $before);
        }
    }

    private function setLimit(Driver $driver): void
    {
        $driver->limit($this->limit, $this->patience());
        $this->isLimited = true;
    }
}
