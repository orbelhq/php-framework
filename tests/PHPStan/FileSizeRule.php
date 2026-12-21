<?php

declare(strict_types=1);

namespace Orbel\Tests\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * The limit of a file (AGENTS.md): 300 lines at most.
 *
 * @implements Rule<FileNode>
 */
final class FileSizeRule implements Rule
{
    private const int MAX_LINES = 300;

    #[Override]
    public function getNodeType(): string
    {
        return FileNode::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $lines = file($scope->getFile(), FILE_IGNORE_NEW_LINES);
        $lines = $lines === false ? [] : $lines;

        if (count($lines) <= self::MAX_LINES) {
            return [];
        }

        $message = sprintf('The file has %d lines, %d at most.', count($lines), self::MAX_LINES);

        return [RuleErrorBuilder::message($message)->identifier('orbel.fileLines')->line(1)->build()];
    }
}
