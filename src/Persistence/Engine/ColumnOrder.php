<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Orbel\Persistence\Statement\Statement;
use RuntimeException;

/**
 * The text of a migration does not show the type of a column that a read or a `DO` makes: only PostgreSQL knows it.
 *
 * @internal
 */
final readonly class ColumnOrder
{
    /** One text rather than one row for each column: an old database can have hundreds of thousands of them. */
    private const string BEFORE = <<<'SQL'
        SELECT coalesce(array_agg(concat_ws(':', attrelid, attnum, atttypid, atttypmod)), '{}')::text
        FROM pg_attribute WHERE attcollation = 'pg_catalog.default'::regcollation
        SQL;

    /**
     * A table that this transaction made or changed stays locked by it: another program can make one meanwhile.
     * A column that comes from a parent keeps the order of the parent.
     */
    private const string ADDED = <<<'SQL'
        WITH RECURSIVE added AS (
            SELECT attrelid, attnum, attrelid::regclass || '.' || quote_ident(attname) AS name, atttypid AS type
            FROM pg_attribute JOIN pg_class ON pg_class.oid = attrelid
            WHERE attcollation = 'pg_catalog.default'::regcollation AND attinhcount = 0
              AND relkind IN ('r', 'p', 'm', 'f', 'v') AND relpersistence <> 't'
              AND attrelid IN (SELECT relation FROM pg_locks WHERE pid = pg_backend_pid())
              AND NOT EXISTS (
                  SELECT 1 FROM unnest(?::text[]) AS before
                  WHERE before = concat_ws(':', attrelid, attnum, atttypid, atttypmod)
              )
              AND NOT EXISTS (
                  SELECT 1 FROM pg_depend
                  WHERE classid = 'pg_class'::regclass AND objid = attrelid AND deptype = 'e'
              )
            UNION ALL
            SELECT attrelid, attnum, name, CASE typbasetype WHEN 0 THEN typelem ELSE typbasetype END
            FROM added JOIN pg_type ON pg_type.oid = type
            WHERE typbasetype <> 0 OR typelem <> 0
        )
        SELECT name FROM added WHERE type = ANY (ARRAY['text', 'varchar', 'bpchar']::regtype[]::oid[])
        ORDER BY attrelid, attnum
        SQL;

    /** @var array<mixed> */
    private array $before;

    public function __construct(private OpenConnection $server)
    {
        $this->before = $server->query(Statement::of(self::BEFORE, []))->firstColumn();
    }

    public function refuseTheOneOfTheDatabase(): void
    {
        $columns = $this->server->query(Statement::of(self::ADDED, $this->before))->firstColumn();

        if ($columns !== []) {
            $names = implode(', ', array_filter($columns, is_string(...)));

            throw new RuntimeException(
                "These columns keep the order of this database, and another one can sort them differently: {$names}. "
                . 'Write COLLATE "C" after the type of each one, or after the value that makes it, '
                . 'then start migrate again: nothing has changed (D10).',
            );
        }
    }
}
