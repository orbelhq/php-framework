<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use LogicException;
use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Keeps the modules apart: the code of a module names a class of another module only when the map of allowed
 * dependencies lets it, and that map has no cycle. It never names a class in a layer of that module, `Interface` or
 * `Application` (`App\Users\Application\UserRepository`): it goes through the façade at the root of the module.
 * The legacy map lists the dependencies that wait for their removal; they may close a cycle until then. Code under
 * the root namespace of the modules, such as `Orbel`, belongs to one of them.
 *
 * @implements Rule<Node\Name>
 */
final readonly class ModuleDependencyRule implements Rule
{
    /** @var array<string, list<string>> */
    private array $uses;

    /** The first part of the module namespaces, such as `Orbel`: code under it belongs to a module. */
    private string $root;

    /**
     * @param array<string, list<string>> $modules each module namespace, with the modules it may use
     * @param array<string, list<string>> $legacy dependencies allowed until their removal
     *
     * @throws LogicException when the allowed dependencies form a cycle
     */
    public function __construct(private array $modules, array $legacy)
    {
        if (!self::acyclic($modules)) {
            throw new LogicException('The allowed dependencies between modules form a cycle.');
        }

        $this->uses = self::merge($modules, $legacy);
        $this->root = explode('\\', (string) array_key_first($modules))[0];
    }

    #[Override]
    public function getNodeType(): string
    {
        return Node\Name::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $namespace = (string) $scope->getNamespace();
        $from = $this->moduleOf($namespace);
        $to = $this->moduleOf($node->toString());

        return match (true) {
            $from === '' => $this->outsideModules($namespace),
            in_array($to, $this->allowed($from), true) => self::outsideLayers($from, $to, $node->toString()),
            default => [self::error($from, $to)],
        };
    }

    /**
     * @return list<IdentifierRuleError> an error for code under the root namespace that is in no module
     */
    private function outsideModules(string $namespace): array
    {
        $message = sprintf('The namespace %s is in no module: add its module to parameters.orbel.modules.', $namespace);
        $error = RuleErrorBuilder::message($message)->identifier('orbel.moduleDependency')->build();

        return $this->root !== '' && str_starts_with($namespace . '\\', $this->root . '\\') ? [$error] : [];
    }

    /**
     * The module of a namespace or a class name, or an empty string outside every module.
     */
    private function moduleOf(string $name): string
    {
        $holds = static fn(string $module): bool => $name === $module || str_starts_with($name, $module . '\\');

        return array_find(array_keys($this->modules), $holds) ?? '';
    }

    /**
     * @return list<string>
     */
    private function allowed(string $from): array
    {
        return ['', $from, ...$this->uses[$from] ?? []];
    }

    /**
     * Removes the modules that use no remaining module until none is left; a cycle leaves some that all use one.
     *
     * @param array<string, list<string>> $modules
     */
    private static function acyclic(array $modules): bool
    {
        $remaining = array_keys($modules);
        $leaves = array_filter($modules, static fn(array $uses): bool => array_intersect($uses, $remaining) === []);

        if ($leaves === []) {
            return $modules === [];
        }

        return self::acyclic(array_diff_key($modules, $leaves));
    }

    /**
     * @param array<string, list<string>> $modules
     * @param array<string, list<string>> $legacy
     *
     * @return array<string, list<string>>
     */
    private static function merge(array $modules, array $legacy): array
    {
        $names = array_keys($modules + $legacy);
        $uses = static fn(string $module): array => [...$modules[$module] ?? [], ...$legacy[$module] ?? []];

        return array_combine($names, array_map($uses, $names));
    }

    /**
     * @return list<IdentifierRuleError> an error when the class is in the `Interface` or `Application` layer of
     *     another module
     */
    private static function outsideLayers(string $from, string $to, string $class): array
    {
        $layer = preg_match('/^(?:Interface|Application)\\\\/', substr($class, strlen($to) + 1)) === 1;
        $message = sprintf('%s is in a layer of the module %s: go through the façade at its root.', $class, $to);
        $error = RuleErrorBuilder::message($message)->identifier('orbel.moduleDependency')->build();

        return $layer && $to !== $from ? [$error] : [];
    }

    private static function error(string $from, string $to): IdentifierRuleError
    {
        $message = sprintf('The module %s may not use %s: go through a module it depends on.', $from, $to);

        return RuleErrorBuilder::message($message)->identifier('orbel.moduleDependency')->build();
    }
}
