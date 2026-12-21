<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Orbel\Filesystem\Files;
use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * The limits of a file (AGENTS.md): 300 lines, and 120 characters a line (PER Coding Style).
 *
 * @implements Rule<FileNode>
 */
final readonly class FileSizeRule implements Rule
{
    private const int MAX_LINES = 300;

    private const int MAX_WIDTH = 120;

    #[Override]
    public function getNodeType(): string
    {
        return FileNode::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $lines = self::lines($scope->getFile());
        $wide = array_filter($lines, static fn(string $line): bool => mb_strlen($line) > self::MAX_WIDTH);

        return [...self::longFile(count($lines)), ...array_map(self::wideLine(...), array_keys($wide), $wide)];
    }

    /**
     * @return list<string>
     */
    private static function lines(string $file): array
    {
        return explode("\n", rtrim(Files::contents($file), "\n"));
    }

    private static function wideLine(int $index, string $line): IdentifierRuleError
    {
        $message = sprintf('The line has %d characters, %d at most.', mb_strlen($line), self::MAX_WIDTH);

        return RuleErrorBuilder::message($message)->identifier('orbel.lineWidth')->line($index + 1)->build();
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private static function longFile(int $lines): array
    {
        $message = sprintf('The file has %d lines, %d at most.', $lines, self::MAX_LINES);
        $error = RuleErrorBuilder::message($message)->identifier('orbel.fileLines')->line(1)->build();

        return $lines > self::MAX_LINES ? [$error] : [];
    }
}
