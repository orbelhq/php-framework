<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Refuses vague names (AGENTS.md): a class, function, method, property, parameter or variable whose name holds a
 * word such as `data` or `manager` says nothing of its role.
 *
 * @implements Rule<Node>
 */
final readonly class NamingRule implements Rule
{
    private const array VAGUE = [
        'data', 'datas', 'item', 'items', 'temp', 'tmp', 'helper', 'helpers', 'manager', 'managers', 'util', 'utils',
        'misc', 'stuff', 'thing', 'things', 'foo', 'bar', 'baz',
    ];

    #[Override]
    public function getNodeType(): string
    {
        return Node::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $names = $node instanceof Node\Expr\Variable ? [self::variableName($node)] : self::declaredNames($node);

        return array_merge(...array_map(self::errorsOf(...), $names));
    }

    private static function variableName(Node\Expr\Variable $variable): string
    {
        return is_string($variable->name) ? $variable->name : '';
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
        return $parameter->var instanceof Node\Expr\Variable ? self::variableName($parameter->var) : '';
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
