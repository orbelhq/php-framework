<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;

/**
 * Measures a function, a method or a closure. The closures it holds count in it.
 */
final class FunctionMetrics
{
    /** Each of these nodes opens a path through the code. */
    private const array BRANCHES = [
        Node\Stmt\If_::class, Node\Stmt\ElseIf_::class, Node\Stmt\For_::class, Node\Stmt\Foreach_::class,
        Node\Stmt\While_::class, Node\Stmt\Do_::class, Node\Stmt\Catch_::class, Node\Expr\Ternary::class,
        Node\Expr\BinaryOp\BooleanAnd::class, Node\Expr\BinaryOp\BooleanOr::class,
        Node\Expr\BinaryOp\LogicalAnd::class, Node\Expr\BinaryOp\LogicalOr::class,
        Node\Expr\BinaryOp\Coalesce::class, Node\Expr\AssignOp\Coalesce::class,
    ];

    /** Clauses of a statement, counted with it rather than as statements of their own. */
    private const array CLAUSES = [
        Node\Stmt\Nop::class, Node\Stmt\Else_::class, Node\Stmt\ElseIf_::class, Node\Stmt\Case_::class,
        Node\Stmt\Catch_::class, Node\Stmt\Finally_::class,
    ];

    /**
     * @return array{lines: int, statements: int, complexity: int, nesting: int}
     */
    public static function of(FunctionLike $function): array
    {
        $body = $function->getStmts() ?? [];

        return [
            'lines' => self::lines($body),
            'statements' => count(new NodeFinder()->find($body, self::isStatement(...))),
            'complexity' => 1 + count(new NodeFinder()->find($body, self::isBranch(...))),
            'nesting' => self::nesting($body),
        ];
    }

    /**
     * From the first line of the first statement to the last line of the last one.
     *
     * @param array<Node\Stmt> $body
     */
    private static function lines(array $body): int
    {
        if ($body === []) {
            return 0;
        }

        return end($body)->getEndLine() - reset($body)->getStartLine() + 1;
    }

    private static function isStatement(Node $node): bool
    {
        return $node instanceof Node\Stmt && !in_array($node::class, self::CLAUSES, true);
    }

    /**
     * A `case` or a `match` arm opens a path unless it is the default one.
     */
    private static function isBranch(Node $node): bool
    {
        return match (true) {
            $node instanceof Node\Stmt\Case_ => $node->cond !== null,
            $node instanceof Node\MatchArm => $node->conds !== null,
            default => in_array($node::class, self::BRANCHES, true),
        };
    }

    /**
     * @param array<Node\Stmt> $body
     */
    private static function nesting(array $body): int
    {
        $depth = new NestingDepth();
        $traverser = new NodeTraverser($depth);
        $traverser->traverse($body);

        return $depth->deepest();
    }
}
