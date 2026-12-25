<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\NamedValues;
use Orbel\Tests\Fixtures\MysqlOnSqlite;
use Orbel\Tests\Fixtures\PostgresOnSqlite;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class NamedValuesTest extends TestCase
{
    /**
     * @param list<mixed> $values
     */
    #[TestWith(['SELECT :b, :a', 'SELECT ?, ?', [null, 1]])]
    #[TestWith(['SELECT :a,:b,:a', 'SELECT ?,?,?', [1, null, 1]])]
    #[TestWith(['SELECT 1--:a, :b', 'SELECT 1--?, ?', [1, null]])]
    #[TestWith(['SELECT :a, ::a, @x := :b', 'SELECT ?, ::a, @x := ?', [1, null]])]
    public function testEachNameTakesItsValueInTheOrderOfTheStatement(string $sql, string $written, array $values): void
    {
        self::assertSame([$written, $values], self::numbered($sql));
    }

    #[TestWith(["':a'"])]
    #[TestWith(["'it''s :a'"])]
    #[TestWith(["'\\':a'"])]
    #[TestWith(['":a"'])]
    #[TestWith(['"a "":a"'])]
    #[TestWith(['"\\":a"'])]
    #[TestWith(["'', `:a`"])]
    #[TestWith(["1 /* it's\n:a */"])]
    #[TestWith(['1 /***:a * / **/'])]
    #[TestWith(["1 -- it's :a\n"])]
    #[TestWith(["1 # it's :a\n"])]
    #[TestWith(["1 --\n"])]
    public function testANameInATextOrACommentIsNoValue(string $text): void
    {
        self::assertSame(["SELECT ?, $text, ?", [1, null]], self::numbered("SELECT :a, $text, :b"));
    }

    /**
     * @return array{string, array<array-key, mixed>}
     */
    private static function numbered(string $sql): array
    {
        return NamedValues::numbered(new MysqlOnSqlite(), $sql, ['a' => 1, ':b' => null]);
    }

    public function testAMistakeInTheNamesIsLeftToPdo(): void
    {
        $mysql = new MysqlOnSqlite();
        $missing = ['SELECT :a, :c', ['a' => 1]];
        $unknown = ['SELECT :a', ['a' => 1, 'c' => 2]];

        self::assertSame($missing, NamedValues::numbered($mysql, ...$missing));
        self::assertSame($unknown, NamedValues::numbered($mysql, ...$unknown));
    }

    public function testTheOtherDatabasesTakeTheNames(): void
    {
        $statement = ['SELECT :a, :a', ['a' => 1]];

        self::assertSame($statement, NamedValues::numbered(new PostgresOnSqlite(), ...$statement));
    }

    public function testALongTextIsReadToItsEnd(): void
    {
        $text = "'" . str_repeat("it''s \\' long ", 100_000) . "'";

        $numbered = NamedValues::numbered(new MysqlOnSqlite(), "SELECT $text, :a", ['a' => 1]);

        self::assertSame(["SELECT $text, ?", [1]], $numbered);
    }
}
