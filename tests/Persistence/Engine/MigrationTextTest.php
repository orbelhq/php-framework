<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\Engine\MigrationText;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MigrationTextTest extends TestCase
{
    #[TestDox('Changes the type of $sql')]
    #[TestWith(['CREATE TABLE notes (body TEXT NOT NULL)', 'CREATE TABLE notes (body LONG NOT NULL)'])]
    #[TestWith(['ALTER TABLE notes ADD COLUMN text TEXT;', 'ALTER TABLE notes ADD COLUMN text LONG;'])]
    #[TestWith(["CREATE TABLE notes (-- Ann's\nbody TEXT)", "CREATE TABLE notes (-- Ann's\nbody LONG)"])]
    public function testFindsTheTypeOfAColumn(string $sql, string $changed): void
    {
        self::assertSame($changed, new MigrationText($sql)->withType(MigrationText::LONG_TEXT, 'LONG')->sql);
    }

    #[TestDox('Leaves $sql as it is')]
    #[TestWith(["INSERT INTO notes (body) VALUES ('Send TEXT now')"])]
    #[TestWith(["INSERT INTO notes (body) VALUES ('It''s, a TEXT')"])]
    #[TestWith(["COMMENT ON TABLE notes IS \$\$Ann's TEXT\$\$"])]
    #[TestWith(['SELECT count(distinct text), name text FROM notes'])]
    #[TestWith(['CREATE TABLE "TEXT" (id BIGINT) /* no TEXT */'])]
    public function testLeavesWhatIsNotAType(string $sql): void
    {
        self::assertSame($sql, new MigrationText($sql)->withType(MigrationText::LONG_TEXT, 'LONG')->sql);
    }

    #[TestDox('Writes $sql as $changed')]
    #[TestWith(['CREATE TABLE towns (name VARCHAR(20))', 'CREATE TABLE towns (name VARCHAR(20) COLLATE "C")'])]
    #[TestWith(['CREATE TABLE towns (name varchar(20))', 'CREATE TABLE towns (name varchar(20) COLLATE "C")'])]
    #[TestWith(['CREATE TABLE towns (name TEXT)', 'CREATE TABLE towns (name TEXT COLLATE "C")'])]
    #[TestWith(["a varchar(2) DEFAULT 'x'::varchar(2)", "a varchar(2) COLLATE \"C\" DEFAULT 'x'::varchar(2)"])]
    public function testSortsAColumnByItsBytes(string $sql, string $changed): void
    {
        self::assertSame($changed, new MigrationText($sql)->sortedByBytes()->sql);
    }

    #[TestDox('Does not sort $sql')]
    #[TestWith(['CREATE TABLE notes (body TEXT COLLATE "POSIX")'])]
    #[TestWith(['CREATE TABLE notes (body varchar(20) collate "POSIX")'])]
    #[TestWith(['SELECT CAST(id AS TEXT) FROM notes'])]
    #[TestWith(["select cast(id as\n varchar(20))"])]
    #[TestWith(['create or replace function one(a varchar(20)) returns varchar(20) as $$select a$$'])]
    public function testSortsNothingThatIsNotAColumn(string $sql): void
    {
        self::assertSame($sql, new MigrationText($sql)->sortedByBytes()->sql);
    }

    /** @param list<string> $statements */
    #[TestDox('Separates the statements of $sql')]
    #[TestWith(["DELETE FROM a;\nDELETE FROM b;", ['DELETE FROM a', 'DELETE FROM b']])]
    #[TestWith(["DELETE FROM a; -- the old ones\nDELETE FROM b", ['DELETE FROM a', 'DELETE FROM b']])]
    #[TestWith(["INSERT INTO a VALUES ('Dear;\nAnn');", ["INSERT INTO a VALUES ('Dear;\nAnn')"]])]
    #[TestWith(["-- Ann's notes;\nDELETE FROM a;\n", ['DELETE FROM a']])]
    #[TestWith(["INSERT INTO a VALUES ('x\n-- y\nz')", ["INSERT INTO a VALUES ('x\n-- y\nz')"]])]
    public function testSeparatesTheStatements(string $sql, array $statements): void
    {
        self::assertSame($statements, new MigrationText($sql)->withoutLineComments()->statements());
    }

    public function testReadsAVeryLongComment(): void
    {
        $sql = '/*' . str_repeat('a * ', 500_000) . "*/\nDELETE FROM a";

        self::assertSame([$sql], new MigrationText($sql)->withoutLineComments()->statements());
    }

    #[TestWith(['withoutLineComments'])]
    #[TestWith(['statements'])]
    public function testRefusesWhatPhpCannotRead(string $method): void
    {
        $sql = new MigrationText("INSERT INTO a VALUES ('" . str_repeat("''", 2_000_000) . "')");

        $this->expectExceptionMessage('too long');

        $method === 'statements' ? $sql->statements() : $sql->withoutLineComments();
    }
}
