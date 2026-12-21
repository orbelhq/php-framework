<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Analyser\Scope;

/**
 * The functions that wait for their refactoring (`parameters.orbel.legacy`), named `Class::method` or `function`.
 * A closure belongs to the function that holds it. The list only shrinks: a function leaves it once it meets the
 * limits, and new code never joins it.
 */
final readonly class Legacy
{
    /** @var array<string, true> */
    private array $functions;

    /**
     * @param list<string> $functions
     */
    public function __construct(array $functions)
    {
        $this->functions = array_fill_keys($functions, true);
    }

    /**
     * Whether the function of the node, or else the function that holds the scope, waits for its refactoring.
     */
    public function holds(Scope $scope, ?FunctionLike $function = null): bool
    {
        return isset($this->functions[self::nameOf($scope, $function)]);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->functions);
    }

    /**
     * The name of the function of the node as the list writes it, or else of the function that holds the scope.
     */
    public static function nameOf(Scope $scope, ?FunctionLike $function = null): string
    {
        return match (true) {
            $function instanceof ClassMethod => self::member($scope, (string) $function->name),
            $function instanceof Function_ => (string) $function->namespacedName,
            default => self::enclosing($scope),
        };
    }

    private static function enclosing(Scope $scope): string
    {
        return self::member($scope, $scope->getFunction()?->getName() ?? '');
    }

    private static function member(Scope $scope, string $function): string
    {
        $class = $scope->getClassReflection()?->getName();

        return $class === null ? $function : $class . '::' . $function;
    }
}
