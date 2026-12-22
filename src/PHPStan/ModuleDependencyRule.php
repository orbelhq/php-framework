<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use LogicException;
use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\Namespace_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * Keeps the modules apart: the code of a module names a class of another module only when the map of allowed
 * dependencies lets it, and that map has no cycle. It never names a class in a layer of that module, `Interface`,
 * `Application` or `Infrastructure` (`App\Users\Infrastructure\UserRepository`): it goes through the façade at the
 * root of the module, which gives the models of `Domain`.
 * The first segment of the first key of the map gives the root, so modules sit right under a root of one segment,
 * such as `App`. A namespace right under it that the map does not list, such as `App\Http`, is a module that uses no
 * other module, and that each module of the map may use. Code right in the root namespace is in no module. An empty
 * map checks nothing.
 *
 * @implements Rule<Namespace_>
 */
final readonly class ModuleDependencyRule implements Rule
{
    /** The first part of the module namespaces, such as `Orbel`: code under it belongs to a module. */
    private string $root;

    /**
     * @param array<string, list<string>> $modules each module namespace, with the modules it may use
     *
     * @throws LogicException when the allowed dependencies form a cycle
     */
    public function __construct(private array $modules)
    {
        if (!self::acyclic($modules)) {
            throw new LogicException('The allowed dependencies between modules form a cycle.');
        }

        $this->root = explode('\\', (string) array_key_first($modules))[0];
    }

    #[Override]
    public function getNodeType(): string
    {
        return Namespace_::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $namespace = (string) $node->name;
        $from = $this->moduleOf($namespace);
        $refusal = $from === ''
            ? fn(): string => $this->outsideModules($namespace)
            : fn(string $class): string => $this->crossing($from, $class);

        return ClassNames::errors($node, 'orbel.moduleDependency', $refusal);
    }

    /**
     * Why a module may not use a class, empty when it may.
     */
    private function crossing(string $from, string $class): string
    {
        $to = $this->moduleOf(self::namespaceOf($class));

        return $this->mayUse($from, $to) ? self::behindFacade($from, $to, $class) : $this->notListed($from, $to);
    }

    /**
     * Why the code right in the root namespace is refused: it is in no module.
     */
    private function outsideModules(string $namespace): string
    {
        $message = sprintf('The code of %1$s is in no module: move it into one, such as %1$s\\Orders.', $namespace);

        return $namespace !== '' && $namespace === $this->root ? $message : '';
    }

    /**
     * The module of a namespace: the module of the map that holds it, else its namespace right under the root, such
     * as `App\Http` for `App\Http\Middleware`, else an empty string outside every module.
     */
    private function moduleOf(string $namespace): string
    {
        $holds = static fn(string $module): bool => str_starts_with($namespace . '\\', $module . '\\');

        return array_find(array_keys($this->modules), $holds) ?? $this->rightUnderTheRoot($namespace);
    }

    /**
     * The namespace right under the root that holds a namespace, such as `App\Http` for `App\Http\Middleware`, or an
     * empty string outside the root.
     */
    private function rightUnderTheRoot(string $namespace): string
    {
        $parts = explode('\\', $namespace);

        return $parts[0] === $this->root && count($parts) > 1 ? $parts[0] . '\\' . $parts[1] : '';
    }

    /**
     * Whether a module may use another: one it lists, or, for a module of the map, one the map does not list.
     */
    private function mayUse(string $from, string $to): bool
    {
        return in_array($to, $this->allowed($from), true)
            || (array_key_exists($from, $this->modules) && !array_key_exists($to, $this->modules));
    }

    /**
     * The namespace of a class name, such as `App\Users` for `App\Users\User`, or an empty string for a global name.
     */
    private static function namespaceOf(string $class): string
    {
        $last = strrpos($class, '\\');

        return $last === false ? '' : substr($class, 0, $last);
    }

    /**
     * @return list<string>
     */
    private function allowed(string $from): array
    {
        return ['', $from, ...$this->modules[$from] ?? []];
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
     * Why a class of another module is refused: it is in its `Interface`, `Application` or `Infrastructure` layer.
     */
    private static function behindFacade(string $from, string $to, string $class): string
    {
        $layer = preg_match('/^(?:Interface|Application|Infrastructure)\\\\/', substr($class, strlen($to) + 1)) === 1;
        $message = sprintf('%s is in a layer of the module %s: go through the façade at its root.', $class, $to);

        return $layer && $to !== $from ? $message : '';
    }

    /**
     * Why the map does not allow a use: a module of the map goes through a module it depends on, a module that the
     * map does not list joins it.
     */
    private function notListed(string $from, string $to): string
    {
        $remedy = array_key_exists($from, $this->modules)
            ? 'go through a module it depends on'
            : sprintf('list %s in parameters.orbel.modules with the modules it uses', $from);

        return sprintf('The module %s may not use %s: %s.', $from, $to, $remedy);
    }
}
