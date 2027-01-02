<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\Engine\MigrationText;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TextColumnsTest extends TestCase
{
    private const array TOWNS = ['postgresql' => <<<'SQL'
        CREATE TABLE towns (text text NOT NULL, varchar varchar, name VARCHAR (20), -- the town
            "code" char(2), note character varying(20), area NUMERIC(10, 2), size text CHECK (size <> 'L'));
        ALTER TABLE towns ADD COLUMN street text;
        ALTER TABLE towns ADD words text[], ADD COLUMN IF NOT EXISTS lines varchar(20) ARRAY DEFAULT '{}'::text[];
        ALTER TABLE towns ALTER COLUMN area TYPE text USING area::text, ALTER code SET DATA TYPE varchar;
        SQL];

    private const array UNSORTED = ['postgresql' => <<<'SQL'
        SELECT attname AS name FROM pg_attribute JOIN pg_collation ON pg_collation.oid = attcollation
        WHERE attrelid = 'towns'::regclass AND collname <> 'C'
        SQL];

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesNoColumnInTheOrderOfTheDatabase(string $server): void
    {
        $base = TestDatabase::empty($server);
        $engine = $base->connection->engine;

        $sql = self::TOWNS[$engine->name()] ?? 'CREATE TABLE towns (name TEXT)';

        array_map($base->prepare(...), $engine->steps($sql));

        $unsorted = Statement::of(self::UNSORTED[$engine->name()] ?? 'SELECT 1 WHERE 1 = 0', []);
        self::assertSame([], $base->connection->rows($unsorted));
    }

    #[TestDox('Writes $sorted')]
    #[TestWith(['CREATE TABLE towns (name VARCHAR(20) COLLATE "C")'])]
    #[TestWith(['CREATE TABLE towns (name varchar(20) COLLATE "C")'])]
    #[TestWith(['CREATE TYPE town AS (name TEXT COLLATE "C")'])]
    #[TestWith(['CREATE GLOBAL TEMPORARY TABLE a (b TEXT COLLATE "C")'])]
    #[TestWith(['CREATE DOMAIN town AS TEXT COLLATE "C"'])]
    #[TestWith(['CREATE TABLE a (text text COLLATE "C", type text COLLATE "C")'])]
    #[TestWith(['CREATE TABLE a (b NUMERIC(10, 2), c text COLLATE "C")'])]
    #[TestWith(['ALTER TABLE a ADD COLUMN text text COLLATE "C"'])]
    #[TestWith(['ALTER TABLE a ADD COLUMN IF NOT EXISTS b text COLLATE "C"'])]
    #[TestWith(['ALTER TABLE a ALTER COLUMN b TYPE text COLLATE "C" USING b'])]
    #[TestWith(['ALTER TYPE a ADD ATTRIBUTE b text COLLATE "C"'])]
    #[TestWith(['CREATE DOMAIN town TEXT COLLATE "C"'])]
    #[TestWith(['CREATE SCHEMA a CREATE TABLE b (c TEXT COLLATE "C")'])]
    #[TestWith(['CREATE TABLE towns (name TEXT COLLATE "C")'])]
    #[TestWith(["ALTER TABLE b ADD a varchar(2) COLLATE \"C\" DEFAULT 'x'::varchar(2)"])]
    #[TestWith(['CREATE TABLE a (prénom TEXT COLLATE "C", "x""y" TEXT COLLATE "C", a$b TEXT COLLATE "C")'])]
    #[TestWith(['CREATE UNLOGGED TABLE a (b TEXT COLLATE "C")'])]
    #[TestWith(['CREATE FOREIGN TABLE a (b TEXT COLLATE "C") SERVER c'])]
    #[TestWith(['ALTER FOREIGN TABLE a ADD b "text" COLLATE "C"'])]
    #[TestWith(['CREATE TABLE a (b TEXT COLLATE "C" CHECK (b <> c), c TEXT COLLATE "C" DEFAULT \'(,\')'])]
    public function testSortsAColumnByItsBytes(string $sorted): void
    {
        $sql = str_replace(' COLLATE "C"', '', $sorted);

        self::assertSame($sorted, new MigrationText($sql)->sortedByBytes()->sql);
    }

    #[TestDox('Sorts a column of type $type')]
    #[TestWith(['TEXT[]'])]
    #[TestWith(['TEXT [ 3 ][3]'])]
    #[TestWith(['TEXT ARRAY'])]
    #[TestWith(['TEXT STORAGE EXTERNAL'])]
    #[TestWith(['bpchar COMPRESSION pglz'])]
    #[TestWith(['VARCHAR(20) ARRAY[3]'])]
    #[TestWith(['VARCHAR'])]
    #[TestWith(['VARCHAR (20)'])]
    #[TestWith(['VARCHAR(20)[]'])]
    #[TestWith(['VARCHAR( 20 )'])]
    #[TestWith(['CHAR(2)'])]
    #[TestWith(['CHARACTER'])]
    #[TestWith(['text'])]
    #[TestWith(['varchar'])]
    #[TestWith(['pg_catalog.text'])]
    #[TestWith(['NATIONAL CHARACTER VARYING(2)'])]
    #[TestWith(['NCHAR(2)'])]
    #[TestWith(['character varying'])]
    #[TestWith(['character varying(20)'])]
    public function testSortsEachTypeOfText(string $type): void
    {
        $sql = new MigrationText("CREATE TABLE towns (name {$type}, code {$type} NOT NULL)")->sortedByBytes()->sql;

        self::assertSame(
            "CREATE TABLE towns (name {$type} COLLATE \"C\", code {$type} COLLATE \"C\" NOT NULL)",
            $sql,
        );
    }

    public function testSortsAColumnNearAComment(): void
    {
        $sql = "-- Ann's;\n/* ; */ CREATE /* a */ TABLE a (-- (b, c)\n b /* d */ varchar/* e */ (20)-- f\n)";

        $sorted = new MigrationText($sql)->sortedByBytes()->sql;

        self::assertStringEndsWith('(20) COLLATE "C" )', (string) preg_replace('/\s+/', ' ', $sorted));
    }

    #[TestDox('Does not sort $sql')]
    #[TestWith(['CREATE TABLE notes (body TEXT COLLATE "POSIX")'])]
    #[TestWith(['CREATE TABLE notes (body varchar(20) collate "POSIX")'])]
    #[TestWith(['SELECT CAST(id AS TEXT) FROM notes'])]
    #[TestWith(["select cast(id as\n varchar(20))"])]
    #[TestWith(['create or replace function one(a varchar(20)) returns varchar(20) as $$select a$$'])]
    #[TestWith(["CREATE FUNCTION one(a TEXT DEFAULT 'x', b TEXT) RETURNS TEXT RETURN a"])]
    #[TestWith(["COMMENT ON FUNCTION one(TEXT, TEXT) IS 'one'"])]
    #[TestWith(['ALTER FUNCTION one(TEXT, TEXT) STABLE'])]
    #[TestWith(['DROP FUNCTION one(TEXT, TEXT)'])]
    #[TestWith(['CREATE TABLE a (text BIGINT, CONSTRAINT text CHECK (text > 1))'])]
    #[TestWith(['CREATE TABLE a (LIKE text)'])]
    #[TestWith(['ALTER TABLE a ADD text BIGINT, DROP COLUMN varchar, ALTER text TYPE BIGINT'])]
    #[TestWith(['ALTER TABLE a ADD CONSTRAINT text UNIQUE (text)'])]
    #[TestWith(['ALTER TABLE a ADD COLUMN text BIGINT'])]
    #[TestWith(['CREATE TABLE a AS SELECT b, c text FROM d'])]
    #[TestWith(['CREATE TYPE letters AS RANGE (subtype = TEXT)'])]
    #[TestWith(['CREATE TABLE towns AS SELECT CAST(1 AS pg_catalog.VARCHAR(20))'])]
    #[TestWith(["CREATE TABLE towns AS SELECT VARCHAR 'x', TEXT 'x'"])]
    #[TestWith(["CREATE TABLE towns (id BIGINT);\nDROP FUNCTION one(TEXT);"])]
    #[TestWith(['ALTER TABLE towns ADD code BIGINT DEFAULT length(NULL::character varying(20))'])]
    #[TestWith(['CREATE TABLE a (b text NOT NULL COLLATE "POSIX", c BIGINT)'])]
    #[TestWith(["CREATE TABLE a (b text DEFAULT ', (' CHECK (b > 'a') COLLATE \"C\")"])]
    #[TestWith(['CREATE TABLE a AS (SELECT b, c text FROM d)'])]
    #[TestWith(['CREATE TABLE a AS WITH b(c) AS (VALUES (1)) SELECT c, c text FROM b'])]
    #[TestWith(['CREATE FUNCTION domain(a BIGINT, b TEXT) RETURNS TEXT RETURN b'])]
    public function testSortsNothingThatIsNotAColumn(string $sql): void
    {
        self::assertSame($sql, new MigrationText($sql)->sortedByBytes()->sql);
    }
}
