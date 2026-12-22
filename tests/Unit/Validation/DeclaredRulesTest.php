<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use InvalidArgumentException;
use Orbel\Routing\Router;
use Orbel\Validation\DeclaredRules;
use Orbel\Validation\Rule;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DeclaredRulesTest extends TestCase
{
    #[TestWith(['required | integer|  min:-1.5', 'required|integer|min:-1.5'])]
    #[TestWith(['numeric|max:80|in:0.5,1:', 'numeric|max:80|in:0.5,1:'])]
    #[TestWith([' unique: users |in:draft, published', 'unique:users|in:draft,published'])]
    #[TestWith([' ', ''])]
    #[TestWith(['in:10:30,|unique:users|exists:venues', 'in:10:30,|unique:users|exists:venues'])]
    public function testTheRulesAreWrittenOneWay(string $rules, string $written): void
    {
        self::assertSame(['field' => $written], DeclaredRules::of(['field' => $rules]));
    }

    #[TestWith(['min', 'min:3'])]
    #[TestWith(['min:a3', 'min:3'])]
    #[TestWith(['min:3,4', 'min:3'])]
    #[TestWith(['min:3a', 'min:3'])]
    #[TestWith(['max:a80', 'max:80'])]
    #[TestWith(['max:1.', 'max:80'])]
    #[TestWith(['max:80a', 'max:80'])]
    #[TestWith(['in', 'in:draft,published'])]
    #[TestWith(['in:,', 'in:draft,published'])]
    #[TestWith(['unique', 'unique:users'])]
    #[TestWith(['unique:users,email', 'unique:users'])]
    #[TestWith(['exists:users,id', 'exists:users'])]
    #[TestWith(['string:80', 'string'])]
    public function testARuleWithOtherArgumentsIsRefused(string $rule, string $example): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            sprintf('The field "age" has the rule "%s": write it as "%s".', $rule, $example),
        ));

        DeclaredRules::of(['name' => 'required', 'age' => 'required|' . $rule]);
    }

    public function testARouteReadsItsRulesWhenItIsDeclared(): void
    {
        $route = new Router()->get('/users', static fn(): array => [])->rules(['age' => 'required | integer']);
        self::assertSame(['age' => 'required|integer'], $route->rules);

        $this->expectExceptionObject(new InvalidArgumentException('Unknown validation rule "number".'));
        $route->rules(['age' => 'number']);
    }

    public function testAResourceMayHaveAFieldThatIsOnlyRequired(): void
    {
        $router = new Router();
        $router->resource('tags', ['name' => 'required|unique:tags']);
        $rules = array_column($router->routes, 'rules');

        self::assertSame(['name' => '', 'sort' => 'in:id,name,-id,-name'], $rules[0] ?? null);
        self::assertContains(['name' => 'unique:tags'], $rules);
        self::assertSame([], Rule::parse(''));
    }

    public function testAResourceReadsItsRulesOneWay(): void
    {
        $router = new Router();
        $router->resource('users', ['name' => 'required | string', 'avatar' => 'nullable | image']);
        $rules = array_column($router->routes, 'rules');

        self::assertSame(['name' => 'string', 'sort' => 'in:id,name,-id,-name'], $rules[0] ?? null);
        self::assertContains(['name' => 'string', 'avatar' => 'nullable|image'], $rules);
    }
}
