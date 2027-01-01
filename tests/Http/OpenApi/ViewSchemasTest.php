<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi;

use LogicException;
use Orbel\Domain\ShortName;
use Orbel\Http\OpenApi\ViewSchemas;
use Orbel\Tests\Http\OpenApi\Shop\CategoryView;
use Orbel\Tests\Http\OpenApi\Shop\FreeListView;
use Orbel\Tests\Http\OpenApi\Shop\FreeObjectView;
use Orbel\Tests\Http\OpenApi\Shop\OrderStatus;
use Orbel\Tests\Http\OpenApi\Shop\OrderView;
use Orbel\Tests\Http\OpenApi\Shop\Priority;
use Orbel\Tests\Http\OpenApi\Shop\TreeView;
use Orbel\Validation\Schema\NamedSchemas;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Witness\Parcels\Application\ParcelView;

final class ViewSchemasTest extends TestCase
{
    /** @param array<string, mixed> $expected */
    #[DataProvider('fields')]
    public function testSaysWhatEachFieldShows(string $field, array $expected): void
    {
        self::assertSame($expected, self::described(OrderView::class)->at('OrderView', 'properties', $field));
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function fields(): iterable
    {
        $statuses = [OrderStatus::Open->value, OrderStatus::Closed->value];
        $priorities = [Priority::Low->value, Priority::High->value];
        $order = ['$ref' => '#/components/schemas/OrderView'];

        yield 'an identifier' => ['id', ['type' => 'string', 'format' => 'uuid']];
        yield 'a boolean' => ['isPaid', ['type' => 'boolean']];
        yield 'a number' => ['quantity', ['type' => 'integer', 'format' => 'int64']];
        yield 'a text that can miss' => ['note', ['anyOf' => [['type' => 'string'], ['type' => 'null']]]];
        yield 'a decimal' => ['weight', ['type' => 'string', 'format' => 'decimal']];
        yield 'a time' => ['placedAt', ['type' => 'string', 'format' => 'date-time']];
        yield 'a value of one field' => ['phone', ['type' => 'string']];
        yield 'an enum of texts' => ['status', ['type' => 'string', 'enum' => $statuses]];
        yield 'an enum of numbers' => ['priority', ['type' => 'integer', 'enum' => $priorities]];
        yield 'a list of views' => ['parts', ['type' => 'array', 'items' => $order]];
    }

    public function testShowsEachFieldEachTime(): void
    {
        $views = self::described(OrderView::class);

        self::assertSame($views->namesAt('OrderView', 'properties'), $views->at('OrderView', 'required'));
    }

    public function testWritesAValueOfSeveralFieldsAsAnObject(): void
    {
        $insurance = ['ParcelView', 'properties', 'insurance', 'anyOf', 0, 'required'];

        self::assertSame(['amount', 'currency'], self::described(ParcelView::class)->at(...$insurance));
    }

    public function testNamesAValueThatHoldsItself(): void
    {
        $category = ['$ref' => '#/components/schemas/Category'];
        $views = self::described(CategoryView::class);

        self::assertSame($category, $views->at('CategoryView', 'properties', 'category'));
        self::assertSame(['anyOf' => [$category, ['type' => 'null']]], $views->at('Category', 'properties', 'parent'));
    }

    public function testNamesAValueWhoseOnlyFieldHoldsItself(): void
    {
        $tree = ['$ref' => '#/components/schemas/Tree'];

        self::assertSame(['type' => 'array', 'items' => $tree], self::described(TreeView::class)->at('Tree'));
    }

    public function testRefusesAListWithoutItsClass(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            FreeListView::class . '::$labels is a list. Say its class, such as #[ListOf(OrderLineView::class)] (E9).',
        );

        self::described(FreeListView::class);
    }

    public function testRefusesATypeThatNobodyCanDescribe(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(FreeObjectView::class . '::$anything has a type that nobody can describe.');

        self::described(FreeObjectView::class);
    }

    /** @param class-string $view */
    private static function described(string $view): WrittenJson
    {
        $named = new NamedSchemas(ShortName::of(...), '#/components/schemas/');
        new ViewSchemas($named)->of($view);

        return WrittenJson::of($named->all());
    }
}
