<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Database\Database;
use PDOException;
use Psr\Log\LoggerInterface;

/**
 * Whether the database takes the writes, which `GET /ready` tells, and the log each time that it changes.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class DatabaseState
{
    public const string READ_ONLY = 'read_only';

    private const string READ_WRITE = 'read_write';

    private string $last = self::READ_WRITE;

    public function __construct(private readonly Database $database, private readonly LoggerInterface $logger) {}

    /**
     * `read_write`, or `read_only` while the database answers and refuses the writes.
     *
     * @throws PDOException when it does not answer
     */
    public function now(): string
    {
        $state = $this->database->isWritable() ? self::READ_WRITE : self::READ_ONLY;

        if ($state !== $this->last) {
            $this->logger->warning('The database is now {state}.', ['state' => $state]);
        }

        return $this->last = $state;
    }
}
