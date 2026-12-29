<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use PDOException;
use RuntimeException;

/**
 * The sentence of the database can quote what a person sent, so the message does not repeat it.
 *
 * @internal
 */
final class SqlError extends RuntimeException
{
    /** The state that SQL gives to a connection that failed. */
    public const string CONNECTION_FAILURE = '08006';

    /** The state that SQL gives to a statement that is correct, but refused. */
    public const string NOT_SUPPORTED = '0A000';

    /** The state that PostgreSQL gives to a statement that is too big. */
    public const string LIMIT_EXCEEDED = '54000';

    /**
     * @param string $state the five characters of the SQL standard
     * @param int $number the one of the database, or 0
     * @param string $constraint the one that refused, when the database names it apart
     */
    public function __construct(
        public readonly string $state,
        public readonly string $sentence,
        public readonly int $number = 0,
        public readonly string $constraint = '',
    ) {
        parent::__construct("SQL error {$state}");
    }

    /**
     * The drivers give no number to it, only a sentence, where the name of the server is between quotes.
     * `SSL SYSCALL` tells that the network was cut.
     */
    public function isAboutEncryption(): bool
    {
        return preg_match('/ SSL\b(?! SYSCALL)| certificate /', $this->sentence) === 1;
    }

    public static function of(PDOException $error): self
    {
        $number = $error->errorInfo[1] ?? 0;

        return new self((string) $error->getCode(), $error->getMessage(), is_int($number) ? $number : 0);
    }
}
