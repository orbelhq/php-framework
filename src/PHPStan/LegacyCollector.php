<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * Collects each function of the legacy list, and each closure it holds, with whether it meets the strict limits and
 * names, for {@see LegacyListRule}.
 *
 * @implements Collector<FunctionLike, array{string, bool, int}>
 */
final readonly class LegacyCollector implements Collector
{
    public function __construct(private Legacy $legacy) {}

    #[Override]
    public function getNodeType(): string
    {
        return FunctionLike::class;
    }

    /**
     * @return array{string, bool, int}|null the name in the list, whether it meets the strict limits, and its line
     */
    #[Override]
    public function processNode(Node $node, Scope $scope): ?array
    {
        if (!$this->legacy->holds($scope, $node)) {
            return null;
        }

        $strict = FunctionSizeRule::meetsStrictLimits($node) && !NamingRule::declaresVagueNames($node);

        return [Legacy::nameOf($scope, $node), $strict, $node->getStartLine()];
    }
}
