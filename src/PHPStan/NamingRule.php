<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Refuses vague names (AGENTS.md): a class, function, method, property, parameter or variable whose name holds a
 * word such as `data` or `manager` says nothing of its role. The names that a legacy function declares, and its
 * parameters, are public (named arguments) and wait for the next major version; its other variables are checked.
 *
 * @implements Rule<Node>
 */
final readonly class NamingRule implements Rule
{
    private const array VAGUE = [
        'data', 'datas', 'item', 'items', 'temp', 'tmp', 'helper', 'helpers', 'manager', 'managers', 'util', 'utils',
        'misc', 'stuff', 'thing', 'things', 'foo', 'bar', 'baz',
    ];

    public function __construct(private Legacy $legacy) {}

    #[Override]
    public function getNodeType(): string
    {
        return Node::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $legacy = $this->legacy->holds($scope, $node instanceof Node\FunctionLike ? $node : null);
        $names = self::namesOf($node, $legacy, self::keptNames($scope, $legacy));

        return array_merge(...array_map(self::errorsOf(...), $names));
    }

    /**
     * Whether the name of the function or of one of its parameters is vague.
     */
    public static function declaresVagueNames(Node\FunctionLike $function): bool
    {
        return array_any(self::functionNames($function), static fn(string $name): bool => self::errorsOf($name) !== []);
    }

    /**
     * The names that the node declares or uses, without those that a legacy function keeps.
     *
     * @param list<string> $kept the names of variables that a legacy function keeps
     *
     * @return list<string>
     */
    private static function namesOf(Node $node, bool $legacy, array $kept): array
    {
        return match (true) {
            $node instanceof Node\Expr\Variable => [self::variableName($node, $kept)],
            $legacy => [],
            default => self::declaredNames($node),
        };
    }

    /**
     * In a legacy function, its parameters: their names are public (named arguments) and wait for the next major
     * version.
     *
     * @return list<string>
     */
    private static function keptNames(Scope $scope, bool $legacy): array
    {
        $function = $legacy ? $scope->getFunction() : null;
        $parameters = $function?->getOnlyVariant()->getParameters() ?? [];

        return array_map(static fn(ParameterReflection $parameter): string => $parameter->getName(), $parameters);
    }

    /**
     * @param list<string> $kept
     */
    private static function variableName(Node\Expr\Variable $variable, array $kept): string
    {
        $name = is_string($variable->name) ? $variable->name : '';

        return in_array($name, $kept, true) ? '' : $name;
    }

    /**
     * @return list<string>
     */
    private static function declaredNames(Node $node): array
    {
        return match (true) {
            $node instanceof Node\FunctionLike => self::functionNames($node),
            $node instanceof Node\Stmt\ClassLike, $node instanceof Node\PropertyItem, $node instanceof Node\Const_,
            $node instanceof Node\Stmt\EnumCase => [(string) $node->name],
            default => [],
        };
    }

    /**
     * @return list<string> the name of the function, unless it is a closure, and of its parameters
     */
    private static function functionNames(Node\FunctionLike $function): array
    {
        $parameters = array_map(self::parameterName(...), array_values($function->getParams()));

        return match (true) {
            $function instanceof Node\Stmt\ClassMethod,
            $function instanceof Node\Stmt\Function_ => [$function->name->toString(), ...$parameters],
            default => $parameters,
        };
    }

    private static function parameterName(Node\Param $parameter): string
    {
        return $parameter->var instanceof Node\Expr\Variable ? self::variableName($parameter->var, []) : '';
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function errorsOf(string $name): array
    {
        $vague = array_intersect(self::words($name), self::VAGUE);

        return $vague === [] ? [] : [self::error($name, $vague)];
    }

    /**
     * @return list<string>
     */
    private static function words(string $name): array
    {
        $words = preg_split('/_|(?<=[a-z])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])|(?<=\D)(?=\d)|(?<=\d)(?=\D)/', $name);

        return array_map(strtolower(...), $words === false ? [] : $words);
    }

    /**
     * @param array<string> $vague
     */
    private static function error(string $name, array $vague): IdentifierRuleError
    {
        $message = sprintf('The name "%s" is vague (%s): name what it holds or does.', $name, implode(', ', $vague));

        return RuleErrorBuilder::message($message)->identifier('orbel.vagueName')->build();
    }
}
