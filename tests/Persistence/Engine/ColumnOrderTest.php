<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\Engine\ColumnOrder;
use Orbel\Persistence\Engine\Engine;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Only PostgreSQL sorts by its own order, so there is nothing to refuse on the two others. */
final class ColumnOrderTest extends TestCase
{
    private const string OLD = <<<'SQL'
        BEGIN READ WRITE;
        CREATE DOMAIN word AS text;
        CREATE TABLE old (note text, size text, day BIGINT) PARTITION BY RANGE (day);
        CREATE TABLE plain (note text);
        CREATE VIEW shown AS SELECT note FROM plain;
        CREATE TABLE sorted (note text COLLATE "C", day BIGINT);
        COMMIT
        SQL;

    private const array REFUSED = [
        'CREATE TABLE a AS SELECT 1::text AS b, 2 AS c' => 'a.b',
        "CREATE TABLE a AS SELECT 'x'::varchar(20) AS b, 'x'::char(2) AS \"C\"" => 'a.b, a."C"',
        "CREATE TABLE a AS SELECT ARRAY['x'] AS b" => 'a.b',
        "CREATE MATERIALIZED VIEW a AS SELECT 'x' AS b" => 'a.b',
        'CREATE VIEW a AS SELECT day::text AS b, note FROM sorted' => 'a.b',
        'CREATE VIEW a AS SELECT note FROM plain' => 'a.note',
        'CREATE OR REPLACE VIEW shown AS SELECT note, 1::text AS b FROM plain' => 'shown.b',
        'DO $$ BEGIN CREATE TABLE a (b text) PARTITION BY LIST (b); END $$' => 'a.b',
        'DO $$ BEGIN CREATE SCHEMA s; CREATE TABLE s.a (b text); END $$' => 's.a.b',
        'DO $$ BEGIN ALTER TABLE old ADD b text; END $$' => 'old.b',
        'DO $$ BEGIN ALTER TABLE old ALTER note TYPE varchar(20); END $$' => 'old.note',
        'DO $$ BEGIN CREATE TABLE a (b text); EXCEPTION WHEN division_by_zero THEN NULL; END $$' => 'a.b',
        'CREATE DOMAIN words AS word[]; CREATE DOMAIN lines AS words; CREATE TABLE a (b lines)' => 'a.b',
        'CREATE FOREIGN DATA WRAPPER w; CREATE SERVER v FOREIGN DATA WRAPPER w; '
            . 'CREATE FOREIGN TABLE a (b text) SERVER v' => 'a.b',
    ];

    private const array ACCEPTED = [
        'CREATE TABLE a AS SELECT 1::text COLLATE "C" AS b',
        'DO $$ BEGIN CREATE TABLE a (b text COLLATE "POSIX"); END $$',
        'CREATE VIEW a AS SELECT day::text COLLATE "C" AS b, note FROM sorted',
        'CREATE EXTENSION citext; CREATE VIEW a AS SELECT note::citext AS b FROM plain',
        'CREATE EXTENSION citext; CREATE VIEW a AS SELECT 1::text AS b; ALTER EXTENSION citext ADD VIEW a',
        'CREATE OR REPLACE VIEW shown AS SELECT note, 1 AS b FROM plain',
        'CREATE EXTENSION citext; CREATE DOMAIN c AS citext; CREATE TABLE a (b citext, c citext[], d c)',
        'CREATE EXTENSION citext; CREATE TABLE a AS SELECT 1::text AS b; ALTER EXTENSION citext ADD TABLE a',
        'ALTER TABLE old ADD b BIGINT; CREATE INDEX notes ON plain (note); ALTER TABLE old RENAME TO older',
        "ALTER TABLE old RENAME note TO title; ALTER TABLE old ALTER title SET DEFAULT ''",
        'CREATE TABLE a PARTITION OF old FOR VALUES FROM (1) TO (2)',
        'CREATE TABLE a AS SELECT 1::text AS b; DROP TABLE a',
        'CREATE TEMPORARY TABLE a AS SELECT 1::text AS b',
    ];

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNamesEachColumnInTheOrderOfTheDatabase(string $server): void
    {
        $expected = self::only($server, self::REFUSED);

        self::assertSame($expected, self::refusals($server, array_keys($expected)));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAcceptsTheOthers(string $server): void
    {
        $expected = self::only($server, array_fill_keys(self::ACCEPTED, ''));

        self::assertSame($expected, self::refusals($server, array_keys($expected)));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesTheTableThatAnotherProgramMakes(string $server): void
    {
        $base = TestDatabase::empty($server);
        $other = $base->connection->engine->open();

        $base->connection->migrate(static function () use ($base, $other, $server): void {
            $base->connection->script('CREATE TABLE a (b BIGINT)');
            array_map($other->run(...), array_keys(self::only($server, [self::OLD => ''])));
        });

        self::assertSame([], $base->reads()->rows('SELECT b FROM a'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testChangesNothingUntilTheOrderIsWritten(string $server): void
    {
        $base = TestDatabase::empty($server);
        $file = 'CREATE TABLE a AS SELECT CAST(1 AS CHAR(2)) AS b';

        try {
            $base->connection->migrate(static fn() => $base->connection->script($file));
        } catch (RuntimeException) {
            $base->connection->migrate(static fn() => $base->connection->script('CREATE TABLE a (b BIGINT)'));
        }

        self::assertCount(str_starts_with($server, 'postgresql') ? 0 : 1, $base->reads()->rows('SELECT b FROM a'));
    }

    /**
     * @template T of string
     * @param array<T, string> $cases
     * @return array<T, string>
     */
    private static function only(string $server, array $cases): array
    {
        return str_starts_with($server, 'postgresql') ? $cases : [];
    }

    /**
     * @param list<string> $files
     * @return array<string, string> the columns that each one names
     */
    private static function refusals(string $server, array $files): array
    {
        $engine = TestDatabase::empty($server)->connection->engine;
        array_map($engine->open()->run(...), array_keys(self::only($server, [self::OLD => ''])));

        return array_combine($files, array_map(
            static fn(string $sql): string => self::refusal($engine, $sql),
            $files,
        ));
    }

    private static function refusal(Engine $engine, string $sql): string
    {
        $server = $engine->open();
        $server->run('BEGIN READ WRITE');
        $order = new ColumnOrder($server);
        $server->run($sql);

        try {
            $order->refuseTheOneOfTheDatabase();
        } catch (RuntimeException $refusal) {
            return preg_match('/: (.+)\. Write COLLATE "C"/', $refusal->getMessage(), $found) === 1 ? $found[1] : '?';
        }

        return '';
    }
}
