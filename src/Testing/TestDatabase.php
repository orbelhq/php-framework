<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\DatabaseUrl;
use Orbel\Database\Dialect;

/**
 * The database of the tests of a project on PostgreSQL or MySQL, made new before each test. A test runs outside any
 * transaction, so that its writes commit, are refused and are tried again as those of the running API are.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class TestDatabase
{
    /** How a server names the database that a connection has open. */
    private const array NAME = [
        'mysql' => 'SELECT DATABASE() AS name',
        'pgsql' => 'SELECT current_database() AS name',
    ];

    /**
     * Erases the database of MySQL, or the schema that PostgreSQL has open, for the migrations to write it again: a
     * test sees the rows that they add, and none of another test. The one of SQLite, in memory, is new already.
     *
     * @throws DatabaseException when the server says that the open database is not the one of the tests
     */
    public static function renew(Database $database): void
    {
        $dialect = $database->dialect();

        if ($dialect === Dialect::Sqlite) {
            return;
        }

        /** @var array{name: string} $open */
        $open = $database->select(self::NAME[$dialect->value])[0];

        if (!str_ends_with($open['name'], DatabaseUrl::TEST)) {
            throw new DatabaseException(sprintf(
                'The tests erase their database, whose name ends with "%s": "%s" is another one.',
                ...[DatabaseUrl::TEST, $open['name']],
            ));
        }

        $database->erase();
    }
}
