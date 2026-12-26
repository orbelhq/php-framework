<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\FileNode;

/**
 * Reads the parts of each file and what they name, for {@see TablesRule}, which follows them through the project.
 *
 * @phpstan-import-type Packed from CodePart
 *
 * @implements Collector<FileNode, list<Packed>>
 */
final readonly class PartCollector implements Collector
{
    public function __construct(private string $project, private DatabaseClasses $databases) {}

    #[Override]
    public function getNodeType(): string
    {
        return FileNode::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $file = substr($scope->getFile(), strlen($this->project) + 1);

        return array_map($this->packed(...), CodePart::in($file, $node->getNodes()));
    }

    /**
     * @return Packed
     */
    private function packed(CodePart $part): array
    {
        $uses = array_map(fn(CodeUse $use): CodeUse
            => new CodeUse($use->name, $use->line, $this->databases->has($use->name)), $part->uses);

        return new CodePart($part->unit, $part->file, $part->reach, $uses)->packed();
    }
}
