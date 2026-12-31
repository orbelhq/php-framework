<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Statement;

use DateTimeImmutable;
use LogicException;
use Orbel\Decimal\Decimal;
use Orbel\Domain\ValueFields;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\Warehouse\CrateId;
use Orbel\Tests\Persistence\Warehouse\CrateState;
use Orbel\Tests\Persistence\Warehouse\Label;
use Orbel\Tests\Persistence\Warehouse\Price;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class StatementTest extends TestCase
{
    private const string ID = '01a2bf1d-e9d1-7391-8617-055f7d613e48';

    #[Before]
    public static function readTheValues(): void
    {
        ValueFields::readAtTheStart([Label::class, Price::class]);
    }

    #[DataProvider('values')]
    public function testWritesEachKindOfValueAsTheDatabasesReadIt(mixed $value, bool|int|string|null $written): void
    {
        self::assertSame([$written], Statement::of('SELECT ?', [$value])->values);
    }

    /** @return iterable<string, array{mixed, bool|int|string|null}> */
    public static function values(): iterable
    {
        yield 'a text' => ['Books', 'Books'];
        yield 'nothing' => [null, null];
        yield 'an identifier' => [new CrateId(self::ID), self::ID];
        yield 'an enum' => [CrateState::Open, 'open'];
        yield 'a number' => [new Decimal('2.5'), 2_500_000];
        yield 'a time of another zone' => [
            new DateTimeImmutable('2026-12-28T10:00:00.123+01:00'),
            '2026-12-28 09:00:00.123',
        ];
        yield 'a value of one field' => [new Label('Books'), 'Books'];
    }

    public function testRefusesAValueOfSeveralFields(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('has several fields, so it is not one value of a statement.');

        Statement::of('SELECT ?', [new Price(5, new Label('XOF'))]);
    }

    public function testRefusesAFloat(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The core does not store a value of the type float.');

        Statement::of('SELECT ?', [0.1]);
    }

    /** @param list<string> $values */
    #[TestWith([[]], 'too few')]
    #[TestWith([['Ada', 'Bob']], 'too many')]
    public function testRefusesAnotherNumberOfValues(array $values): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Give one value for each ? of "SELECT ?".');

        Statement::of('SELECT ?', $values);
    }

    #[TestWith(["SELECT '?', ?", "SELECT '?', ?"], 'a sign in a text')]
    #[TestWith(["SELECT 'it''s ?', ?", "SELECT 'it''s ?', ?"], 'a quote in a text')]
    #[TestWith(["SELECT ? -- why?\n", "SELECT ? -- why?\n"], 'a comment')]
    #[TestWith(['SELECT ? /* why? */', 'SELECT ? /* why? */'], 'a long comment')]
    #[TestWith(['SELECT "why?", ?', 'SELECT "why?", ?'], 'a name')]
    #[TestWith(['SELECT tags ?? ?', 'SELECT tags ?? ?'], 'the operator of PostgreSQL')]
    #[TestWith(['SELECT ARRAY[?]', 'SELECT ARRAY[?]'], 'an array of PostgreSQL')]
    #[TestWith(['SELECT 1 [AND id = ?]', 'SELECT 1 AND id = ?'], 'an optional part')]
    public function testCountsOnlyThePlacesOfAValue(string $sql, string $written): void
    {
        self::assertSame([$written, ['Ada']], array_values((array) Statement::of($sql, ['Ada'])));
    }

    #[TestWith(['[AND closed = 0] AND id = ?'], 'no value')]
    #[TestWith(['[and a = ? OR b = ?]'], 'two values')]
    public function testRefusesAnOptionalPartWithoutExactlyOneValue(string $sql): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A part between brackets holds one ?');

        Statement::of($sql, array_fill(0, substr_count($sql, '?'), 'Ada'));
    }

    #[TestWith(['id NOT IN (?)'], 'a part')]
    #[TestWith(['NOT id IN (?)'], 'the other order')]
    #[TestWith(['NOT (c.id IN (?))'], 'between brackets')]
    #[TestWith(['[AND id not in ( ? )]'], 'an optional part')]
    public function testRefusesAnEmptyListOfWhatIsLeftOut(string $sql): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('NOT IN has an empty list.');

        Statement::of($sql, [[]]);
    }

    public function testRefusesAListThatHoldsNothing(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A list of values holds null');

        Statement::of('id IN (?)', [['Ada', null]]);
    }

    public function testLeavesOutTheOptionalPartOfNoValue(): void
    {
        self::assertSame('SELECT 1 ', Statement::of('SELECT 1 [AND id NOT IN (?)]', [null])->sql);
    }

    public function testRefusesATextThatPostgreSqlWouldCut(): void
    {
        $this->expectException(UnexpectedValueException::class);

        Statement::of('SELECT ?', ["Ada\0Bob"]);
    }

    public function testNumbersItsPlacesForPostgreSql(): void
    {
        $statement = Statement::of("SELECT '?', tags ?? ? FROM books WHERE id = ? -- ?", ['a', 7]);

        self::assertSame("SELECT '?', tags ? $1 FROM books WHERE id = $2 -- ?", $statement->withNumberedPlaces());
    }
}
