<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;

/**
 * Keeps the files of `routes/` above the layers: a route calls the controller of a domain, in `Interface`, never its
 * use cases nor its storage.
 *
 * @implements Rule<FileNode>
 */
final readonly class RoutesFileRule implements Rule
{
    public function __construct(private string $project) {}

    #[Override]
    public function getNodeType(): string
    {
        return FileNode::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $routes = implode(DIRECTORY_SEPARATOR, [$this->project, 'routes', '']);
        $isRoutes = str_starts_with($scope->getFile(), $routes);

        return $isRoutes ? ClassNames::errors($node->getNodes(), 'orbel.routesFile', self::refusal(...)) : [];
    }

    /**
     * Why a routes file may not use a class, empty when it may.
     */
    private static function refusal(string $class): string
    {
        $isRefused = in_array(Layer::of($class), ['Application', 'Infrastructure'], true)
            || preg_match('/^(?:' . LayerConcernRule::STORAGE . ')/i', $class) === 1;
        $message = 'A routes file never uses %s: it is for a controller of Interface to call the use case.';

        return $isRefused ? sprintf($message, $class) : '';
    }
}
