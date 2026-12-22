<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeFinder;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * The class names that the code of a namespace writes, wherever they are: PHPStan shows a rule those of the types,
 * not those of `new Invoice()`, `Invoice::of()` or `instanceof Invoice`.
 */
final readonly class ClassNames
{
    /**
     * An error on the line of each name that is refused.
     *
     * @param callable(string): string $refusal why a name is refused, empty when it is not
     *
     * @return list<IdentifierRuleError>
     */
    public static function errors(Namespace_ $code, string $identifier, callable $refusal): array
    {
        $names = new NodeFinder()->findInstanceOf($code->stmts, FullyQualified::class);
        $refused = array_filter($names, static fn(FullyQualified $name): bool => $refusal($name->toString()) !== '');
        $error = static fn(FullyQualified $name): IdentifierRuleError => RuleErrorBuilder::message(
            $refusal($name->toString()),
        )->identifier($identifier)->line($name->getStartLine())->build();

        return array_values(array_map($error, $refused));
    }
}
