<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\NodeFinder;

/**
 * The classes and the functions that some code names, wherever they are.
 */
final class CodeUses
{
    /**
     * @param array<Node> $code
     *
     * @return list<CodeUse>
     */
    public static function in(array $code): array
    {
        $finder = new NodeFinder();
        $names = array_map(
            static fn(FullyQualified $name): CodeUse => new CodeUse($name->toString(), $name->getStartLine()),
            $finder->findInstanceOf($code, FullyQualified::class),
        );
        $calls = array_map(self::calledBy(...), $finder->findInstanceOf($code, FuncCall::class));

        return [...array_values($names), ...array_merge(...array_values($calls))];
    }

    /**
     * The functions that a call may run: PHP looks for one in the namespace, then for its own.
     *
     * @return list<CodeUse>
     */
    private static function calledBy(FuncCall $call): array
    {
        $name = $call->name instanceof Name ? $call->name : null;
        $names = array_filter([$name?->getAttribute('namespacedName'), $name], static fn(mixed $one): bool
            => $one instanceof Name);

        return array_values(array_map(static fn(Name $one): CodeUse
            => new CodeUse($one->toString() . '()', $call->getStartLine()), $names));
    }
}
