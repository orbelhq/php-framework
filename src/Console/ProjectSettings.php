<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * Finds what is wrong in the settings that `orbel check` reads from a project: a map of modules that cannot be read,
 * or that has a cycle, or a pure namespace that holds no code, whose rule would then guard nothing.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ProjectSettings
{
    private const string EMPTY = 'PHPStan settings: orbel.pure lists %s, which holds no code: write the namespace as '
        . 'its files do';

    public function __construct(private ModuleMap $modules, private ProjectCode $code) {}

    /**
     * @return list<string> one line for each setting that is wrong
     */
    public function bypasses(): array
    {
        $modules = $this->modules->read();

        if (is_string($modules)) {
            return ['PHPStan settings: ' . $modules];
        }

        $cycle = self::cycle($modules);
        $message = 'PHPStan settings: orbel.modules has a cycle among %s: remove one of these uses or merge modules';

        return [...$cycle === [] ? [] : [sprintf($message, implode(', ', $cycle))], ...$this->emptyPure()];
    }

    /**
     * A line for each pure namespace without a file: `App\Orders\Domain` is a folder `Orders/Domain`.
     *
     * @return list<string>
     */
    private function emptyPure(): array
    {
        $files = $this->code->files();
        $isEmpty = static function (string $namespace) use ($files): bool {
            $folder = strtr((string) strstr($namespace, '\\'), '\\', '/') . '/';

            return !array_any($files, static fn(string $file): bool => str_contains('/' . $file, $folder));
        };
        $empty = array_filter($this->modules->pure(), $isEmpty);

        return array_values(array_map(static fn(string $name): string => sprintf(self::EMPTY, $name), $empty));
    }

    /**
     * Removes the modules that use no remaining module, or that none uses, until all the others do both: a cycle.
     *
     * @param array<string, list<string>> $modules each module, with the modules it may use
     *
     * @return list<string> the modules left, or none
     */
    private static function cycle(array $modules): array
    {
        $names = array_keys($modules);
        $used = array_merge(...array_values($modules));
        $using = static fn(array $uses): bool => array_any(
            $uses,
            static fn(mixed $module): bool => in_array($module, $names, true),
        );
        $isUsed = static fn(string $module): bool => in_array($module, $used, true);
        $left = array_filter(array_filter($modules, $using), $isUsed, ARRAY_FILTER_USE_KEY);

        return count($left) < count($modules) ? self::cycle($left) : $names;
    }
}
