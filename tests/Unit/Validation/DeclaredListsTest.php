<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use InvalidArgumentException;
use Orbel\Routing\Endpoint;
use Orbel\Routing\PathPattern;
use Orbel\Routing\Route;
use Orbel\Validation\DeclaredRules;
use Orbel\Validation\Rule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DeclaredListsTest extends TestCase
{
    private const array ORDER = [
        'note' => 'required|string',
        'lines' => 'required|array|max:50',
        'lines.*.quantity' => 'required|integer|min:1',
    ];

    private const string UNDECLARED = 'The field "lines.*.quantity" is a field of the list "lines": '
        . 'declare "lines" with "array|max:50".';

    public function testAListAndTheFieldsOfItsElementsAreDeclared(): void
    {
        self::assertSame(self::ORDER, DeclaredRules::of(self::ORDER));
        self::assertSame(['a.b' => 'string'], DeclaredRules::of(['a.b' => 'string']));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function mistakes(): iterable
    {
        $quantity = ['lines.*.quantity' => 'integer'];

        yield 'no list' => [$quantity, self::UNDECLARED];

        yield 'a list that is no array' => [['lines' => 'string|max:9'] + $quantity, self::UNDECLARED];

        yield 'a list without max' => [['lines' => 'array|min:1'] + $quantity, self::UNDECLARED];

        yield 'a file beside a list' => [
            ['lines' => 'array|max:9', 'photo' => 'image'] + $quantity,
            'A route that takes a file reads a form, which gives no type to the fields of a list: use two routes.',
        ];
    }

    /**
     * @param array<string, string> $rules
     */
    #[DataProvider('mistakes')]
    public function testAMistakeInAListStopsTheStart(array $rules, string $message): void
    {
        $this->expectExceptionObject(new InvalidArgumentException($message));

        DeclaredRules::of($rules);
    }

    #[TestWith(['lines.*.a.*.b'])]
    #[TestWith(['lines.*'])]
    #[TestWith(['a.lines.*.b'])]
    #[TestWith(['lines.*.a.b'])]
    #[TestWith(['*'])]
    public function testAListHasOneLevel(string $field): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            sprintf('The field "%s" is no field of a list: write it as "lines.*.quantity".', $field),
        ));

        DeclaredRules::of(['lines' => 'array|max:9', $field => 'string']);
    }

    #[TestWith(['unique:users', 'unique'])]
    #[TestWith(['string|file', 'file'])]
    #[TestWith(['image', 'image'])]
    public function testAnElementHasNoUniqueFieldAndNoFile(string $rules, string $refused): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            sprintf('The field "lines.*.a" of a list cannot have the rule "%s".', $refused),
        ));

        DeclaredRules::of(['lines' => 'array|max:9', 'lines.*.a' => $rules]);
    }

    #[TestWith(['GET'])]
    #[TestWith(['DELETE'])]
    public function testARouteWithoutABodyTakesNoList(string $method): void
    {
        $route = new Route(new Endpoint($method, new PathPattern('/orders')), static fn(): array => []);

        $this->expectExceptionObject(new InvalidArgumentException(
            'The fields of a list, such as "lines.*.quantity", come in the JSON body of a POST, PUT or PATCH.',
        ));

        $route->rules(self::ORDER);
    }

    public function testAPartialUpdateKeepsTheRequiredFieldsOfAnElement(): void
    {
        self::assertSame(
            ['note' => 'string', 'lines' => 'array|max:50', 'lines.*.quantity' => 'required|integer|min:1'],
            Rule::optional(self::ORDER),
        );
    }

    public function testAListIsNoFilter(): void
    {
        self::assertSame(['note' => 'string', 'sort' => 'in:id,note,-id,-note'], Rule::filters(self::ORDER));
    }
}
