<?php

declare(strict_types=1);

namespace Orbel\Tests\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * The limits of a function or method (AGENTS.md): 30 lines, 4 parameters, cyclomatic complexity 10,
 * nesting 3. Closures count in the function that holds them. A constructor may take more parameters: a model
 * lists its fields there. Only the code of `src/` is checked: a test may
 * hold a long expected value.
 *
 * @implements Rule<FunctionLike>
 */
final class FunctionSizeRule implements Rule
{
    private const int MAX_LINES = 30;

    private const int MAX_PARAMETERS = 4;

    private const int MAX_COMPLEXITY = 10;

    private const int MAX_NESTING = 3;

    private const array BRANCHES = [
        Node\Stmt\If_::class, Node\Stmt\ElseIf_::class, Node\Stmt\For_::class, Node\Stmt\Foreach_::class,
        Node\Stmt\While_::class, Node\Stmt\Do_::class, Node\Stmt\Case_::class, Node\Stmt\Catch_::class,
        Node\Expr\Match_::class, Node\Expr\Ternary::class, Node\Expr\BinaryOp\Coalesce::class,
        Node\Expr\BinaryOp\BooleanAnd::class, Node\Expr\BinaryOp\BooleanOr::class,
        Node\Expr\BinaryOp\LogicalAnd::class, Node\Expr\BinaryOp\LogicalOr::class,
    ];

    private const array BLOCKS = [
        Node\Stmt\If_::class, Node\Stmt\For_::class, Node\Stmt\Foreach_::class, Node\Stmt\While_::class,
        Node\Stmt\Do_::class, Node\Stmt\Switch_::class, Node\Stmt\TryCatch::class,
    ];

    /**
     * @param string $directory the only folder checked, such as the project's `src`
     */
    public function __construct(private readonly string $directory) {}

    #[Override]
    public function getNodeType(): string
    {
        return FunctionLike::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $function = $node instanceof Node\Stmt\ClassMethod || $node instanceof Node\Stmt\Function_;

        if (!$function || !str_starts_with($scope->getFile(), $this->directory . '/')) {
            return [];
        }

        $name = $node->name->toString() . '()';
        $statements = $node->getStmts() ?? [];
        $checks = [
            'lines' => [$this->lines($statements), self::MAX_LINES, '%s has %d lines, %d at most.'],
            'parameters' => [
                $name === '__construct()' ? 0 : count($node->getParams()),
                self::MAX_PARAMETERS,
                '%s has %d parameters, %d at most.',
            ],
            'complexity' => [
                1 + count(new NodeFinder()->find($statements, self::isBranch(...))),
                self::MAX_COMPLEXITY,
                '%s has a cyclomatic complexity of %d, %d at most.',
            ],
            'nesting' => [self::nesting($statements), self::MAX_NESTING, '%s nests %d blocks, %d at most.'],
        ];
        $errors = [];

        foreach ($checks as $identifier => [$value, $max, $message]) {
            if ($value > $max) {
                $errors[] = self::error(sprintf($message, $name, $value, $max), $identifier);
            }
        }

        return $errors;
    }

    /**
     * @param array<Node\Stmt> $statements
     */
    private function lines(array $statements): int
    {
        if ($statements === []) {
            return 0;
        }

        return end($statements)->getEndLine() - $statements[array_key_first($statements)]->getStartLine() + 1;
    }

    private static function isBranch(Node $node): bool
    {
        return in_array($node::class, self::BRANCHES, true);
    }

    /**
     * @param array<Node> $nodes
     */
    private static function nesting(array $nodes, int $depth = 0): int
    {
        $deepest = $depth;

        foreach ($nodes as $node) {
            $inner = in_array($node::class, self::BLOCKS, true) ? $depth + 1 : $depth;

            $deepest = max($deepest, self::nesting(self::children($node), $inner));
        }

        return $deepest;
    }

    /**
     * @return list<Node>
     */
    private static function children(Node $node): array
    {
        $children = [];

        foreach (get_object_vars($node) as $value) {
            foreach (is_array($value) ? $value : [$value] as $child) {
                if ($child instanceof Node) {
                    $children[] = $child;
                }
            }
        }

        return $children;
    }

    private static function error(string $message, string $identifier): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)->identifier('orbel.' . $identifier)->build();
    }
}
