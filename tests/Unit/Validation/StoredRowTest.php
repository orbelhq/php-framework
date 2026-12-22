<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use Orbel\Validation\StoredRow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoredRowTest extends TestCase
{
    /**
     * @return array<string, array{string, mixed, mixed}> the rules, the stored value and the value given
     */
    public static function values(): array
    {
        return [
            'a boolean of SQLite or MySQL' => ['required|boolean', 1, true],
            'a boolean in text' => ['boolean', '0', false],
            'a boolean of PostgreSQL or JSON' => ['boolean', false, false],
            'no boolean' => ['boolean', 2, 2],
            'an integer in text' => ['nullable|integer|min:1', '42', 42],
            'no integer' => ['integer', '4.2', '4.2'],
            'a decimal' => ['numeric', '12.50', 12.5],
            'a whole number in text' => ['numeric', '12', 12],
            'no number' => ['numeric', 'twelve', 'twelve'],
            'a list' => ['array|max:3', '["a",{"b":1}]', ['a', ['b' => 1]]],
            'a list of JSON' => ['array', ['a'], ['a']],
            'no list' => ['array', 'a, b', 'a, b'],
            'JSON that is no list' => ['array', '5', '5'],
            'null' => ['nullable|boolean', null, null],
            'digits of a text' => ['required|string', '1', '1'],
        ];
    }

    #[DataProvider('values')]
    public function testAStoredValueTakesTheTypeOfItsRule(string $rules, mixed $stored, mixed $given): void
    {
        $row = new StoredRow(['state' => $rules])->typed(['id' => 1, 'state' => $stored]);

        self::assertSame(['id' => 1, 'state' => $given], $row);
    }

    public function testAFieldThatTheRowLacksIsNotAdded(): void
    {
        self::assertSame(['id' => 1], new StoredRow(['active' => 'boolean'])->typed(['id' => 1]));
    }
}
