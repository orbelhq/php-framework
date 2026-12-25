<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use DateTimeImmutable;
use InvalidArgumentException;
use Orbel\Database\PostgresError;
use Orbel\Database\PostgresValues;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Stringable;

final class PostgresValuesTest extends TestCase
{
    public function testEachPlaceTakesTheNumberOfItsValue(): void
    {
        self::assertSame(
            ['SELECT $1, $2::int WHERE tags ? $3', ['1', null, 'php']],
            PostgresValues::numbered('SELECT ?, ?::int WHERE tags ?? ?', [1, null, 'php']),
        );
        self::assertSame(['SELECT 1', []], PostgresValues::numbered('SELECT 1', []));
    }

    public function testANameWrittenTwiceIsOneValue(): void
    {
        self::assertSame(
            ['SELECT $1,$2,$1, names[1:2], tags ? $2', ['ada', null]],
            PostgresValues::numbered('SELECT :b,:a_1,:b, names[1:2], tags ? :a_1', [':a_1' => null, 'b' => 'ada']),
        );
    }

    #[TestWith(["'?:a'"])]
    #[TestWith(["'it''s ?:a'"])]
    #[TestWith(["'\\', '?:a'"])]
    #[TestWith(["E'\\'?:a'"])]
    #[TestWith(["e'it''s \\\\', '?:a'"])]
    #[TestWith(["SOME'\\', '?:a'"])]
    #[TestWith(["E'\n\\\n?:a'"])]
    #[TestWith(['"?:a"'])]
    #[TestWith(['"a ""?:a"'])]
    #[TestWith(['"\\", "?:a"'])]
    #[TestWith(['$$it\'s ?:a$$'])]
    #[TestWith(["\$body\$ $$ \n?:a\$body\$"])]
    #[TestWith(['$é1$?:a$é1$'])]
    #[TestWith(["1 /* it's\n?:a */"])]
    #[TestWith(['1 /***?:a * / **/'])]
    #[TestWith(['1 /* /* ?:a */ ?:a */'])]
    #[TestWith(["1 -- it's ?:a\n"])]
    #[TestWith(["1 --?:a\n"])]
    #[TestWith(['1::a'])]
    public function testATextOrACommentHoldsNoPlace(string $text): void
    {
        $expected = ["SELECT \$1, $text, \$2", ['1', '2']];

        self::assertSame($expected, PostgresValues::numbered("SELECT ?, $text, ?", [1, 2]));
        self::assertSame($expected, PostgresValues::numbered("SELECT :a, $text, :b", ['a' => 1, 'b' => 2]));
    }

    #[TestWith(['1-?'])]
    #[TestWith(['1/?'])]
    #[TestWith(['price$?'])]
    #[TestWith(['a$b$?'])]
    #[TestWith(['"a"?'])]
    public function testAPlaceMayTouchWhatIsBeforeIt(string $sql): void
    {
        self::assertSame(
            ['SELECT ' . str_replace('?', '$1', $sql) . ' $b$', ['ada']],
            PostgresValues::numbered("SELECT $sql \$b\$", ['ada']),
        );
    }

    /**
     * @param array<array-key, mixed> $values
     */
    #[TestWith(['SELECT ?, ?', ['ada']])]
    #[TestWith(['SELECT ?', ['ada', 'bob']])]
    #[TestWith(['SELECT ?', []])]
    #[TestWith(['SELECT :a, :b', ['a' => 'ada']])]
    #[TestWith(['SELECT :a', ['a' => 'ada', 'b' => 'bob']])]
    #[TestWith(['SELECT :a', ['b' => 'ada']])]
    #[TestWith(['SELECT 1 /* :a */', ['a' => 'ada']])]
    public function testAValueMissingOrLeftIsRefused(string $sql, array $values): void
    {
        $this->expectExceptionObject(
            new PostgresError('HY093', 'The values are not those that the statement names.'),
        );

        PostgresValues::numbered($sql, $values);
    }

    /**
     * @param list<mixed> $values
     */
    #[TestWith(['SELECT ?', ["ada\0bob"]])]
    #[TestWith(["SELECT ? \0", ['ada']])]
    public function testATextThatPhpWouldCutIsRefusedAsPostgresDoes(string $sql, array $values): void
    {
        $this->expectExceptionObject(new PostgresError('22021', 'PostgreSQL has no text with a NUL byte.'));

        PostgresValues::numbered($sql, $values);
    }

    public function testANumberAndAnObjectThatIsATextAreSentAsTexts(): void
    {
        $title = new class implements Stringable {
            #[Override]
            public function __toString(): string
            {
                return 'ada';
            }
        };

        self::assertSame(
            ['SELECT $1, $2, $3', ['7', '1.5', 'ada']],
            PostgresValues::numbered('SELECT ?, ?, ?', [7, 1.5, $title]),
        );
    }

    #[TestWith([new DateTimeImmutable(), 'DateTimeImmutable'])]
    #[TestWith([['ada'], 'array'])]
    public function testAValueThatIsNoTextIsNeverSent(mixed $value, string $type): void
    {
        $this->expectExceptionObject(
            new InvalidArgumentException("A statement takes no value of the type $type: give a text."),
        );

        PostgresValues::numbered('SELECT :value', ['value' => $value]);
    }

    public function testAStatementThatCannotBeReadIsNeverSent(): void
    {
        $this->expectException(PostgresError::class);
        $this->expectExceptionMessageMatches('/^SQLSTATE\[54001\]: The statement cannot be read: .+ exhausted$/');

        PostgresValues::numbered('SELECT 1 ' . str_repeat('/*', 100_000), []);
    }

    public function testALongTextIsReadToItsEnd(): void
    {
        $long = str_repeat("it''s ?? :a /* ", 100_000);

        foreach (["'$long'", "E'$long\\''", "\$\$$long\$\$", '"' . $long . '"', "--$long\n"] as $text) {
            self::assertSame(["SELECT $text, \$1", ['1']], PostgresValues::numbered("SELECT $text, ?", [1]));
        }
    }
}
