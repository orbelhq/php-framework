<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use Closure;
use Orbel\Persistence\Row;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class RowTest extends TestCase
{
    /** @param Closure(Row): mixed $read */
    #[DataProvider('wrongReadings')]
    public function testRefusesAColumnOfAnotherType(Closure $read, string $sentence): void
    {
        $this->expectExceptionObject(new UnexpectedValueException($sentence));

        $read(new Row(['label' => 'Books', 'weight' => 12, 'price' => null]));
    }

    /** @return iterable<string, array{Closure(Row): mixed, string}> */
    public static function wrongReadings(): iterable
    {
        yield 'a text' => [static fn(Row $row): string => $row->text('weight'), 'The column weight is not a text.'];
        yield 'an integer' => [
            static fn(Row $row): int => $row->integer('label'),
            'The column label is not a whole number.',
        ];
        yield 'a boolean' => [
            static fn(Row $row): bool => $row->boolean('weight'),
            'The column weight is not true or false.',
        ];
        yield 'a key' => [
            static fn(Row $row): int|string => $row->textOrInteger('price'),
            'The column price is not a simple value.',
        ];
        yield 'a column that is not there' => [
            static fn(Row $row): string => $row->text('colour'),
            'The column colour was not read.',
        ];
    }

    #[TestWith([12], 'a number')]
    #[TestWith(['12'], 'the text that a sum gives')]
    public function testReadsAWholeNumber(int|string $value): void
    {
        self::assertSame(12, new Row(['total' => $value])->integer('total'));
    }

    #[TestWith([''], 'an empty text')]
    #[TestWith(['now'], 'a word that PHP would understand')]
    #[TestWith(['tomorrow 2026-12-29'], 'a word and a day')]
    public function testRefusesATextThatIsNotATime(string $text): void
    {
        $this->expectExceptionMessage('The column day is not a time.');

        new Row(['day' => $text])->time('day');
    }
}
