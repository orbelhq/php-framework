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

    #[TestDox('Shows only the beginning of $sql')]
    #[TestWith(["UPDATE users SET role = 'member' WHERE id = ?", 'UPDATE users SET role = …'])]
    #[TestWith(['UPDATE users SET role = "member"', 'UPDATE users SET role = …'])]
    #[TestWith(['UPDATE users SET role = $$member$$', 'UPDATE users SET role = …'])]
    #[TestWith(['UPDATE users SET name1 = 0x416E6E', 'UPDATE users SET name1 = …'])]
    #[TestWith(["DELETE FROM users # Ann's\nWHERE name = 'Ann'", 'DELETE FROM users …'])]
    #[TestWith(["DELETE FROM users -- Ann's", 'DELETE FROM users …'])]
    #[TestWith(['DELETE FROM users /* Ann */', 'DELETE FROM users …'])]
    #[TestWith(["-- Ann's\n# Tom\n/* Eve */ DELETE FROM users", 'DELETE FROM users'])]
    #[TestWith(['/* a /* b */ Ann */ DELETE FROM users', '…'])]
    public function testShowsNoValue(string $sql, string $shown): void
    {
        self::assertSame($shown, new MigrationText($sql)->beforeItsValues());
    }

    #[TestDox('Finds "$word" in $sql')]
    #[TestWith(['BEGIN; DELETE FROM a; COMMIT;', 'BEGIN'])]
    #[TestWith(['begin immediate', 'begin'])]
    #[TestWith(['START TRANSACTION', 'START TRANSACTION'])]
    #[TestWith(["DELETE FROM a;\n-- the end\nCOMMIT", 'COMMIT'])]
    #[TestWith(["DELETE FROM a WHERE b = ';'; /* all */ END;", 'END'])]
    #[TestWith(['DELETE FROM a;ROLLBACK', 'ROLLBACK'])]
    #[TestWith(['ABORT', 'ABORT'])]
    #[TestWith(['CREATE TRIGGER t AFTER INSERT ON a BEGIN DELETE FROM b; END; COMMIT', 'COMMIT'])]
    #[TestWith(['CREATE TABLE event (begin BIGINT); COMMIT', 'COMMIT'])]
    #[TestWith(['CREATE VIEW v AS SELECT begin starts FROM event; COMMIT', 'COMMIT'])]
    #[TestWith(['CREATE TRIGGER t AFTER INSERT ON a BEGIN DELETE FROM b WHERE begin < 3; END; END', 'END'])]
    #[TestWith(['CREATE PROCEDURE p() BEGIN DECLARE EXIT HANDLER FOR 1062 BEGIN END; SELECT 1; END; COMMIT', 'COMMIT'])]
    #[TestWith(["SELECT E'it\\'s'; COMMIT; SELECT 'a'", 'COMMIT'])]
    #[TestWith(["SELECT `it's`; COMMIT; SELECT `it's`", 'COMMIT'])]
    #[TestWith(['CREATE FUNCTION f(begin BIGINT) RETURNS BIGINT AS $$$$; COMMIT', 'COMMIT'])]
    #[TestWith(['CREATE TRIGGER t AFTER INSERT ON a BEGIN SELECT begin COLLATE NOCASE; END; COMMIT', 'COMMIT'])]
    #[TestWith(['CREATE TRIGGER t AFTER UPDATE OF begin ON a EXECUTE FUNCTION f(); COMMIT', 'COMMIT'])]
    #[TestWith(['CREATE PROCEDURE p() DELETE FROM a WHERE begin IS NULL; COMMIT', 'COMMIT'])]
    #[TestWith(['CREATE PROCEDURE p() SELECT begin AS b FROM a; COMMIT', 'COMMIT'])]
    #[TestWith(['CREATE PROCEDURE p() SELECT a.begin b FROM a; COMMIT', 'COMMIT'])]
    #[TestWith(['CREATE PROCEDURE p() BEGIN SELECT CASE WHEN 1 THEN begin ELSE 1 END; END; COMMIT', 'COMMIT'])]
    public function testFindsATransaction(string $sql, string $word): void
    {
        self::assertSame($word, new MigrationText($sql)->transaction());
    }

    #[TestWith(['AND'])]
    #[TestWith(['OR'])]
    #[TestWith(['IN'])]
    #[TestWith(['NOT'])]
    #[TestWith(['LIKE'])]
    #[TestWith(['BETWEEN'])]
    public function testFindsATransactionAfterAColumnNamedBegin(string $word): void
    {
        $sql = new MigrationText("CREATE PROCEDURE p() DELETE FROM a WHERE begin {$word} 1; COMMIT");

        self::assertSame('COMMIT', $sql->transaction());
    }

    #[TestDox('Finds no transaction in $sql')]
    #[TestWith(["DELETE FROM a; -- COMMIT;\n/* ; COMMIT; */ INSERT INTO a VALUES ('; COMMIT;')"])]
    #[TestWith(['CREATE TABLE a (begin BIGINT, commit_at BIGINT)'])]
    #[TestWith(['CREATE TRIGGER t AFTER INSERT ON a BEGIN SELECT CASE WHEN 1 THEN 2 END; SELECT 1; END;'])]
    #[TestWith(['CREATE PROCEDURE p() BEGIN IF 1 THEN BEGIN DELETE FROM a; END; END IF; COMMIT; END'])]
    #[TestWith(['CREATE FUNCTION f() RETURNS BIGINT BEGIN ATOMIC SELECT 1; END;'])]
    #[TestWith(['CREATE FUNCTION f() RETURNS trigger AS $$ BEGIN; RETURN NEW; END; $$ LANGUAGE plpgsql'])]
    #[TestWith(['CREATE TRIGGER t BEFORE INSERT ON a FOR EACH ROW IF NEW.b THEN SET NEW.b = 0; END IF;'])]
    #[TestWith(['CREATE PROCEDURE p() WHILE f() DO DELETE FROM a; END WHILE;'])]
    #[TestWith(['CREATE PROCEDURE p() l: LOOP LEAVE l; END LOOP;'])]
    #[TestWith(['CREATE PROCEDURE p() CASE f() WHEN 1 THEN SELECT 1; END CASE;'])]
    #[TestWith(['CREATE EVENT e ON SCHEDULE EVERY 1 DAY DO BEGIN DELETE FROM a; COMMIT; END;'])]
    #[TestWith(['CREATE TRIGGER t AFTER INSERT ON a WHEN CASE WHEN 1 THEN 1 END BEGIN SELECT 1; SELECT 2; END;'])]
    #[TestWith(['CREATE TRIGGER t AFTER INSERT ON a BEGIN UPDATE b SET end = NEW.end, c = NEW.begin; SELECT 2; END;'])]
    #[TestWith(['CREATE DEFINER = CURRENT_USER() TRIGGER t AFTER INSERT ON a FOR EACH ROW BEGIN SELECT 1; END;'])]
    #[TestWith(['ALTER EVENT e DO BEGIN SELECT 1; SELECT 2; END;'])]
    #[TestWith(['SAVEPOINT one; ROLLBACK TO one; ROLLBACK TRANSACTION TO SAVEPOINT one; RELEASE one'])]
    #[TestWith(['CREATE PROCEDURE p() BEGIN l: BEGIN WHILE f() DO SELECT 1; END WHILE; COMMIT; END; COMMIT; END;'])]
    #[TestWith(['CREATE PROCEDURE p() BEGIN DECLARE EXIT HANDLER FOR 1062 BEGIN ROLLBACK; END; COMMIT; END;'])]
    #[TestWith(['CREATE PROCEDURE p() BEGIN LOOP SELECT 1; END LOOP; COMMIT; END;'])]
    #[TestWith(['CREATE PROCEDURE p() BEGIN CASE 1 WHEN 1 THEN SELECT 1; END CASE; COMMIT; END;'])]
    #[TestWith(['CREATE PROCEDURE p() BEGIN IF 1 THEN SELECT 1; ELSE BEGIN SELECT 2; END; END IF; COMMIT; END;'])]
    #[TestWith(['CREATE PROCEDURE p() BEGIN WHILE f() DO BEGIN SELECT 1; END; END WHILE; COMMIT; END;'])]
    #[TestWith(['ROLLBACK WORK TO one'])]
    public function testFindsNoTransaction(string $sql): void
    {
        self::assertSame('', new MigrationText($sql)->transaction());
    }

    /** @param list<string> $statements */
    #[TestDox('Separates the statements of $sql')]
    #[TestWith(["DELETE FROM a;\nDELETE FROM b;", ['DELETE FROM a', 'DELETE FROM b']])]
    #[TestWith(["DELETE FROM a; -- the old ones\nDELETE FROM b", ['DELETE FROM a', 'DELETE FROM b']])]
    #[TestWith(["INSERT INTO a VALUES ('Dear;\nAnn');", ["INSERT INTO a VALUES ('Dear;\nAnn')"]])]
    #[TestWith(["-- Ann's notes;\nDELETE FROM a;\n", ['DELETE FROM a']])]
    #[TestWith(["INSERT INTO a VALUES ('x\n-- y\nz')", ["INSERT INTO a VALUES ('x\n-- y\nz')"]])]
    #[TestWith([
        "CREATE PROCEDURE p() BEGIN\nDECLARE EXIT HANDLER FOR 1062 BEGIN END;\nDELETE FROM c;\nEND;\nDELETE FROM d;",
        ["CREATE PROCEDURE p() BEGIN\nDECLARE EXIT HANDLER FOR 1062 BEGIN END;\nDELETE FROM c;\nEND", 'DELETE FROM d'],
    ])]
    #[TestWith([
        "CREATE PROCEDURE p(begin BIGINT)\nDELETE FROM a WHERE b = begin;\nDELETE FROM d;",
        ["CREATE PROCEDURE p(begin BIGINT)\nDELETE FROM a WHERE b = begin", 'DELETE FROM d'],
    ])]
    #[TestWith([
        "CREATE PROCEDURE p() BEGIN\nIF f() THEN BEGIN\nDELETE FROM c;\nEND;\nEND IF;\nEND;\nDELETE FROM d;",
        ["CREATE PROCEDURE p() BEGIN\nIF f() THEN BEGIN\nDELETE FROM c;\nEND;\nEND IF;\nEND", 'DELETE FROM d'],
    ])]
    #[TestWith([
        "CREATE TRIGGER t AFTER INSERT ON a BEGIN\nDELETE FROM b;\nDELETE FROM c;\nEND;\nDELETE FROM d;",
        ["CREATE TRIGGER t AFTER INSERT ON a BEGIN\nDELETE FROM b;\nDELETE FROM c;\nEND", 'DELETE FROM d'],
    ])]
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
        $sql = new MigrationText('INSERT INTO a VALUES ($$' . str_repeat('a', 2_000_000) . '$$)');

        $this->expectExceptionMessage('too long');

        $method === 'statements' ? $sql->statements() : $sql->withoutLineComments();
    }
}
