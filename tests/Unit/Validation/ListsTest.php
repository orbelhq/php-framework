<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use Orbel\Data\SqlTable;
use Orbel\Data\Table;
use Orbel\Database\Database;
use Orbel\Tests\Fixtures\QueryLog;
use Orbel\Tests\Fixtures\UnreadTables;
use Orbel\Tests\Fixtures\ValidationErrors;
use Orbel\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A list of objects, such as the lines of an order.
 */
final class ListsTest extends TestCase
{
    private const array RULES = [
        'lines' => 'nullable|array|max:3',
        'lines.*.quantity' => 'required|integer|min:1',
        'lines.*.email' => 'nullable|email|lowercase',
    ];

    private const array EXISTS = [
        'product_id' => 'integer|exists:products',
        'lines' => 'array|max:50',
        'lines.*.product_id' => 'required|integer|exists:products',
        'lines.*.gift_id' => 'integer|exists:products',
        'lines.*.shop_id' => 'exists:shops',
    ];

    public function testTheElementsKeepOnlyTheirDeclaredFields(): void
    {
        $lines = [['price' => 0, 'email' => 'Ada@Example.com', 'quantity' => 2], ['quantity' => 1, 'email' => null]];
        $input = new Validator(UnreadTables::get())->validate(['lines' => $lines], self::RULES);

        self::assertSame(
            [['quantity' => 2, 'email' => 'ada@example.com'], ['quantity' => 1, 'email' => null]],
            $input->all()['lines'],
        );
        self::assertFalse($input->list('lines')[0]->has('price'));
    }

    /**
     * @return iterable<string, array{mixed, array<string, list<string>>}>
     */
    public static function refused(): iterable
    {
        yield 'fields of an element' => [[['quantity' => 1], ['quantity' => 0, 'email' => 'x']], [
            'lines.1.quantity' => ['The lines.1.quantity field must be at least 1.'],
            'lines.1.email' => ['The lines.1.email field must be a valid email address.'],
        ]];

        yield 'a missing and a null field' => [[[], ['quantity' => null]], [
            'lines.0.quantity' => ['The lines.0.quantity field is required.'],
            'lines.1.quantity' => ['The lines.1.quantity field is required.'],
        ]];

        yield 'elements that are no object' => [['x', ['quantity' => 1], [3]], [
            'lines.0' => ['The lines.0 field must be an object.'],
            'lines.2' => ['The lines.2 field must be an object.'],
        ]];
    }

    /**
     * @return iterable<string, array{mixed, array<string, list<string>>}>
     */
    public static function noLists(): iterable
    {
        yield 'an object' => [['a' => ['quantity' => 1]], ['lines' => ['The lines field must be a list.']]];

        yield 'too many elements, whose fields are not checked' => [
            [[], [], [], []],
            ['lines' => ['The lines field must be at most 3 items.']],
        ];

        yield 'a text' => ['x', ['lines' => ['The lines field must be an array.']]];
    }

    /**
     * @param array<string, list<string>> $errors
     */
    #[DataProvider('refused')]
    #[DataProvider('noLists')]
    public function testAnErrorNamesThePathOfItsField(mixed $lines, array $errors): void
    {
        self::assertSame(
            $errors,
            ValidationErrors::of(new Validator(UnreadTables::get()), ['lines' => $lines], self::RULES),
        );
    }

    public function testAListMayBeMissingNullOrEmpty(): void
    {
        $validator = new Validator(UnreadTables::get());

        self::assertSame([], $validator->validate([], self::RULES)->all());
        self::assertSame(['lines' => null], $validator->validate(['lines' => null], self::RULES)->all());
        self::assertSame(['lines' => []], $validator->validate(['lines' => []], self::RULES)->all());
    }

    public function testEachTableIsReadOnceWhateverTheNumberOfElements(): void
    {
        $log = new QueryLog();
        $line = ['product_id' => 1, 'gift_id' => 2, 'shop_id' => 1];
        $input = ['product_id' => 2, 'lines' => array_fill(0, 50, $line)];

        self::assertSame([], ValidationErrors::of(self::shop($log), $input, self::EXISTS));
        self::assertSame([
            'SELECT * FROM products WHERE id IN (?, ?)',
            'SELECT * FROM shops WHERE id IN (?)',
        ], $log->queries);
    }

    public function testAnIdOfNoRowIsNamedByItsPath(): void
    {
        $lines = [['product_id' => 1], ['product_id' => 9, 'shop_id' => 'x'], ['product_id' => 'x']];

        self::assertSame([
            'lines.1.product_id' => ['The lines.1.product_id field must be the id of a row of products.'],
            'lines.1.shop_id' => ['The lines.1.shop_id field must be the id of a row of shops.'],
            'lines.2.product_id' => ['The lines.2.product_id field must be an integer.'],
        ], ValidationErrors::of(self::shop(new QueryLog()), ['lines' => $lines], self::EXISTS));
    }

    private static function shop(QueryLog $log): Validator
    {
        foreach (['products', 'shops'] as $table) {
            $log->exec(sprintf('CREATE TABLE %s (id INTEGER PRIMARY KEY)', $table));
            $log->exec(sprintf('INSERT INTO %s VALUES (1), (2)', $table));
        }

        $db = new Database($log);

        return new Validator(static fn(string $name): Table => new SqlTable($db, $name));
    }
}
