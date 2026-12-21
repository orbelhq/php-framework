<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;

/**
 * Finds the deepest nesting of blocks in a body. A closure with a body opens a block, as a loop does.
 */
final class NestingDepth extends NodeVisitorAbstract
{
    private const array BLOCKS = [
        Node\Stmt\If_::class, Node\Stmt\For_::class, Node\Stmt\Foreach_::class, Node\Stmt\While_::class,
        Node\Stmt\Do_::class, Node\Stmt\Switch_::class, Node\Stmt\TryCatch::class, Node\Expr\Closure::class,
    ];

    private int $depth = 0;

    private int $deepest = 0;

    #[Override]
    public function enterNode(Node $node): null
    {
        $this->depth += self::opens($node);
        $this->deepest = max($this->deepest, $this->depth);

        return null;
    }

    #[Override]
    public function leaveNode(Node $node): null
    {
        $this->depth -= self::opens($node);

        return null;
    }

    public function deepest(): int
    {
        return $this->deepest;
    }

    private static function opens(Node $node): int
    {
        return in_array($node::class, self::BLOCKS, true) ? 1 : 0;
    }
}
