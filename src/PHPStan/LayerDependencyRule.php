<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Keeps the layers of a module in order: `Interface` calls `Application`, which calls `Infrastructure`, and each one
 * may use `Domain`, which uses none of them.
 *
 * @implements Rule<Node\Name>
 */
final readonly class LayerDependencyRule implements Rule
{
    /** Each layer, with the layers of its own module it never uses. */
    private const array REFUSED = [
        'Interface' => ['Infrastructure'],
        'Application' => ['Interface'],
        'Domain' => ['Interface', 'Application', 'Infrastructure'],
        'Infrastructure' => ['Interface', 'Application'],
    ];

    /**
     * @param array<string, list<string>> $modules each module namespace, with the modules it may use
     */
    public function __construct(private array $modules) {}

    #[Override]
    public function getNodeType(): string
    {
        return Node\Name::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->toString();
        [$module, $from] = $this->place($scope->getNamespace() . '\\');
        [$used, $to] = $this->place($class);
        $message = sprintf('%s is in %s, which %s never uses: see the layers of a module.', $class, $to, $from);
        $error = RuleErrorBuilder::message($message)->identifier('orbel.layerDependency')->build();

        return $module === $used && self::refuses($from, $to) ? [$error] : [];
    }

    private static function refuses(string $from, string $to): bool
    {
        return in_array($to, self::REFUSED[$from] ?? [], true);
    }

    /**
     * @return array{string, string} the module of a name and its layer, empty when it has none
     */
    private function place(string $name): array
    {
        $holds = static fn(string $module): bool => str_starts_with($name, $module . '\\');
        $module = array_find(array_keys($this->modules), $holds) ?? '';

        return [$module, explode('\\', substr($name, strlen($module) + 1))[0]];
    }
}
