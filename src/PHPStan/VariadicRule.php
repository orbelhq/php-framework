<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Param;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A variadic parameter holds values of one kind, however many. Read by position, `$place[0]` or `[$file, $line] =
 * $place`, it hides parameters from the limit and from the reader.
 *
 * @implements Rule<FunctionLike>
 */
final readonly class VariadicRule implements Rule
{
    #[Override]
    public function getNodeType(): string
    {
        return FunctionLike::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $isHiding = static fn(Param $parameter): bool => $parameter->variadic && self::isReadByPosition(
            self::name($parameter->var),
            $node,
            $scope,
        );

        return array_map(self::error(...), array_values(array_filter($node->getParams(), $isHiding)));
    }

    private static function isReadByPosition(string $name, FunctionLike $function, Scope $scope): bool
    {
        $isRead = static fn(Node $node): bool => self::name(self::positioned($node, $scope)) === $name;

        return new NodeFinder()->findFirst($function->getStmts() ?? [], $isRead) !== null;
    }

    /**
     * What the code reads by a position that it writes, as a number or by the name of a constant, if it does.
     */
    private static function positioned(Node $node, Scope $scope): ?Node
    {
        return match (true) {
            $node instanceof Expr\ArrayDimFetch && self::isPosition($node->dim, $scope) => $node->var,
            $node instanceof Expr\Assign && $node->var instanceof Expr\List_ => $node->expr,
            default => null,
        };
    }

    private static function isPosition(?Expr $key, Scope $scope): bool
    {
        $known = $key === null ? [] : $scope->getType($key)->toArrayKey()->getConstantScalarValues();

        return array_filter($known, is_int(...)) !== [];
    }

    private static function name(?Node $variable): string
    {
        return $variable instanceof Expr\Variable && is_string($variable->name) ? $variable->name : '';
    }

    private static function error(Param $parameter): IdentifierRuleError
    {
        $message = sprintf('$%s is read by position: name each parameter.', self::name($parameter->var));

        return RuleErrorBuilder::message($message)
            ->identifier('orbel.variadic')
            ->line($parameter->getStartLine())
            ->build();
    }
}
