<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Orbel\Routing\Group;
use Orbel\Routing\Route;
use Override;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\UnionType;

/**
 * The limits of a function, a method or a closure (AGENTS.md). A closure is checked on its own and also counts in
 * the function that holds it. The parameters of a value and the lines of a list of routes are not counted: they say
 * what there is, not what to follow.
 *
 * @implements Rule<FunctionLike>
 */
final readonly class FunctionSizeRule implements Rule
{
    /** The limits of every function. */
    private const array STRICT = [
        'lines' => 20, 'statements' => 12, 'complexity' => 5, 'nesting' => 2, 'parameters' => 3,
    ];

    /** The parameters that PHP gives to the handler of its errors: the level, the message, the file and the line. */
    private const int HANDLER = 4;

    private const array MESSAGES = [
        'lines' => '%s has %d lines, %d at most.',
        'statements' => '%s has %d statements, %d at most.',
        'complexity' => '%s has a cyclomatic complexity of %d, %d at most.',
        'nesting' => '%s nests %d blocks, %d at most.',
        'parameters' => '%s has %d parameters, %d at most.',
    ];

    #[Override]
    public function getNodeType(): string
    {
        return FunctionLike::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $exceeds = static fn(int $value, string $measure): bool => $value > self::STRICT[$measure];
        $over = array_filter(self::measures($node, $scope), $exceeds, ARRAY_FILTER_USE_BOTH);
        $error = static fn(int $found, string $measure): IdentifierRuleError => self::error($node, $measure, $found);

        return array_map($error, $over, array_keys($over));
    }

    /**
     * @return array<string, int>
     */
    private static function measures(FunctionLike $function, Scope $scope): array
    {
        return (self::isRouteList($function, $scope) ? ['lines' => 0] : [])
            + FunctionMetrics::of($function)
            + ['parameters' => self::parameters($function, $scope)];
    }

    /**
     * The parameters that the author of the function chose, for its code to work with.
     */
    private static function parameters(FunctionLike $function, Scope $scope): int
    {
        $count = count($function->getParams());
        $isImposed = $count <= self::HANDLER && self::handlesErrors($scope);

        return $isImposed || self::isValue($function, $scope) ? 0 : $count;
    }

    /**
     * Whether it is the constructor of a value, which only names its fields: empty, in a `readonly` class, with public
     * properties alone. A private one is a service that the class works with.
     */
    private static function isValue(FunctionLike $function, Scope $scope): bool
    {
        return $scope->getClassReflection()?->isReadOnly() === true
            && $function->getStmts() === []
            && array_all(
                $function->getParams(),
                static fn(Node\Param $one): bool => $one->isPromoted() && $one->isPublic(),
            );
    }

    /**
     * Whether it is the closure given to `set_error_handler()`: PHP sets its four parameters.
     */
    private static function handlesErrors(Scope $scope): bool
    {
        $calls = $scope->getFunctionCallStack();

        return $calls !== [] && end($calls)->getName() === 'set_error_handler';
    }

    /**
     * Whether the function only returns a list of routes and of groups, with no function written among them: its length
     * says how many there are.
     */
    private static function isRouteList(FunctionLike $function, Scope $scope): bool
    {
        $list = self::returned($function);

        return $list instanceof Node\Expr\Array_
            && array_all($list->items, static fn(Node\ArrayItem $one): bool => self::isRoute($one, $scope))
            && new NodeFinder()->findFirstInstanceOf($list, FunctionLike::class) === null;
    }

    /**
     * What a function gives that does nothing else.
     */
    private static function returned(FunctionLike $function): ?Node\Expr
    {
        $body = $function->getStmts() ?? [];
        $last = end($body);

        return count($body) === 1 && $last instanceof Node\Stmt\Return_ ? $last->expr : null;
    }

    private static function isRoute(Node\ArrayItem $listed, Scope $scope): bool
    {
        $route = new UnionType([new ObjectType(Route::class), new ObjectType(Group::class)]);

        return $route->isSuperTypeOf($scope->getType($listed->value))->yes();
    }

    private static function error(FunctionLike $node, string $measure, int $found): IdentifierRuleError
    {
        $message = sprintf(self::MESSAGES[$measure], self::name($node), $found, self::STRICT[$measure]);

        return RuleErrorBuilder::message($message)->identifier('orbel.' . $measure)->build();
    }

    private static function name(FunctionLike $function): string
    {
        return match (true) {
            $function instanceof Node\Stmt\ClassMethod,
            $function instanceof Node\Stmt\Function_ => $function->name . '()',
            default => 'A closure',
        };
    }
}
