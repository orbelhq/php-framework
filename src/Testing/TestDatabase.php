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
    /** The database that a connection has open, and what holds its tables: with MySQL, the database itself. */
    private const array OPEN = [
        'mysql' => 'SELECT DATABASE() AS name, DATABASE() AS place',
        'pgsql' => 'SELECT current_database() AS name, current_schema() AS place',
    ];

    /** One script, which the server ends even when the tests are stopped in the middle. */
    private const array RENEW = [
        'mysql' => 'DROP DATABASE %1$s; CREATE DATABASE %1$s; USE %1$s',
        'pgsql' => 'DROP SCHEMA %1$s CASCADE; CREATE SCHEMA %1$s',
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

        /** @var array{name: string, place: string} $open */
        $open = $database->select(self::OPEN[$dialect->value])[0];

        if (!str_ends_with($open['name'], DatabaseUrl::TEST)) {
            throw new DatabaseException(sprintf(
                'The tests erase their database, whose name ends with "%s": "%s" is another one.',
                ...[DatabaseUrl::TEST, $open['name']],
            ));
        }

        $database->runScript(sprintf(self::RENEW[$dialect->value], $database->identifier($open['place'])));
    }
}
