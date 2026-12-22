<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\Namespace_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * Keeps the layers of a module in order: `Interface` calls `Application`, which calls `Infrastructure`, and each one
 * may use `Domain`, which uses none of them. Only `Interface` reads a request or writes a response.
 *
 * @implements Rule<Namespace_>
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

    /** What only the `Interface` layer uses; an uploaded file goes down to the storage. */
    private const string HTTP = '/^Psr\\\\Http\\\\(?:Message\\\\(?:Server)?Request|Message\\\\Response|Server\\\\)/';

    /**
     * @param array<string, list<string>> $modules each module namespace, with the modules it may use
     */
    public function __construct(private array $modules) {}

    #[Override]
    public function getNodeType(): string
    {
        return Namespace_::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        [$module, $from] = $this->place($node->name . '\\');

        return ClassNames::errors($node, 'orbel.layerDependency', fn(string $class): string => match (true) {
            self::isHttp($from, $class) => sprintf('%s is HTTP, which only Interface uses, not %s.', $class, $from),
            default => $this->crossing($module, $from, $class),
        });
    }

    private static function isHttp(string $layer, string $class): bool
    {
        return in_array($layer, ['Application', 'Domain', 'Infrastructure'], true)
            && preg_match(self::HTTP, $class) === 1;
    }

    /**
     * Why a layer may not use a class: it is in a layer of the same module that this one never uses.
     */
    private function crossing(string $module, string $from, string $class): string
    {
        [$used, $to] = $this->place($class);
        $message = sprintf('%s is in %s, which %s never uses: see the layers of a module.', $class, $to, $from);

        return $module === $used && self::refuses($from, $to) ? $message : '';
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
