<?php

declare(strict_types=1);

namespace Orbel\Database;

use PDOException;

/**
 * An error of PostgreSQL, with what PDO tells of one: the state of the server, and its message.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class PostgresError extends PDOException
{
    /** The code that PDO gives to a fatal error of PostgreSQL, which has none of its own. */
    private const int FATAL = 7;

    public function __construct(string $state, string $message)
    {
        parent::__construct(sprintf('SQLSTATE[%s]: %s', $state, $message));
        $this->code = $state;
        $this->errorInfo = [$state, self::FATAL, $message];
    }

    /**
     * No answer came: nobody knows what the statement did.
     */
    public static function lost(string $message): self
    {
        return new self('HY000', $message);
    }
}
