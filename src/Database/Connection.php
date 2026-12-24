<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use PDO;
use PDOException;

/**
 * The connection of a `Database`, opened by its first statement. A worker serves requests for days with the same one,
 * which the server may close meanwhile: after `recheck()`, the next statement first asks whether the connection still
 * answers, and opens another one if not. No statement ever runs twice.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Connection
{
    /**
     * A frozen server of MySQL accepts a connection and answers nothing, and the driver would wait for a day: it gives
     * up on a read these seconds after the limit of a statement, which the server itself applies first.
     */
    private const int GRACE = 5;

    /** The time of the driver, a day, for a connection without a limit. */
    private const int NO_LIMIT = 86_400;

    private ?PDO $pdo = null;

    private bool $mustBeChecked = false;

    /** How long a statement may run, in seconds; 0 for the limit of the database itself, if it has one. */
    private int $limit = 0;

    /** Whether the last connection was lost, or could not open: the server may be frozen. */
    private bool $isDoubtful = false;

    /** Whether the open connection has the limit. */
    private bool $isLimited = true;

    /**
     * @param Closure(): PDO $connect
     */
    public function __construct(private readonly Closure $connect) {}

    public function recheck(): void
    {
        $this->mustBeChecked = true;
    }

    /**
     * Limits the next statements, of this connection and of those opened after it.
     */
    public function limit(int $seconds): void
    {
        $this->isLimited = $this->isLimited && $seconds === $this->limit;
        $this->limit = $seconds;
    }

    public function pdo(): PDO
    {
        if ($this->mustBeChecked) {
            $this->forgetIfLost();
        }

        $this->pdo ??= $this->open();

        if (!$this->isLimited) {
            $this->setLimit($this->pdo);
        }

        return $this->pdo;
    }

    private function forgetIfLost(): void
    {
        $this->mustBeChecked = false;

        try {
            $this->pdo?->query('SELECT 1');
        } catch (PDOException) {
            $this->pdo = null;
            $this->isDoubtful = true;
        }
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
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sql = is_string($driver) ? Dialect::tryFrom($driver)?->limit($this->limit) : null;

        if ($sql !== null) {
            $pdo->exec($sql);
        }

        $this->isLimited = true;
    }
}
