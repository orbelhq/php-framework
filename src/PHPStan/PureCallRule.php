<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Keeps the calls of a pure domain pure, as {@see PureRule} does for its classes: it computes, and reaches no file, no
 * server, no process and no setting.
 *
 * @implements Rule<FuncCall>
 */
final readonly class PureCallRule implements Rule
{
    /**
     * @param list<string> $pure
     */
    public function __construct(private array $pure, private ReflectionProvider $functions) {}

    #[Override]
    public function getNodeType(): string
    {
        return FuncCall::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $own = PureRule::holding((string) $scope->getNamespace(), $this->pure);
        $name = $node->name instanceof Name ? $this->functions->resolveFunctionName($node->name, $scope) : null;

        return $own === null || !self::isRefused((string) $name, $own) ? [] : [
            RuleErrorBuilder::message(sprintf(
                '%s() is not for %s, which is pure: it computes, and a port reaches the rest.',
                $name,
                $own,
            ))->identifier('orbel.pure')->build(),
        ];
    }

    /**
     * Whether the function is one of a library, or one of PHP that reaches something else.
     */
    private static function isRefused(string $name, string $own): bool
    {
        return str_contains($name, '\\')
            ? !PureRule::isIn($name, $own)
            : SystemFunctions::has($name);
    }
}
