<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;

/**
 * Finds what is wrong in the settings that `orbel check` reads from a project: an autoloader that would hide code
 * ({@see AutoloadSettings}), a map of modules that cannot be read, that has a cycle, or that leaves out a module: a
 * folder right in a PSR-4 folder of `autoload`. Each module of the map may use a module that the map leaves out.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ProjectSettings
{
    public function __construct(private ProjectCode $code, private ModuleMap $modules) {}

    /**
     * @return list<string> one line for each setting that is wrong
     *
     * @throws FilesystemException when `composer.json` cannot be read or a folder of code cannot be listed
     */
    public function bypasses(): array
    {
        $composer = ComposerManifest::withPackages($this->code->basePath);
        $modules = $this->modules->read();
        $map = is_string($modules)
            ? ['PHPStan settings: ' . $modules]
            : [
                ...self::cycleOf($modules),
                ...$this->unlisted($composer, $modules),
                ...self::foreign($composer, $modules),
            ];

        return [...new AutoloadSettings($composer)->bypasses(), ...$map];
    }

    /**
     * @param array<string, list<string>> $modules
     *
     * @return list<string>
     */
    private static function cycleOf(array $modules): array
    {
        $cycle = self::cycle($modules);
        $message = 'PHPStan settings: orbel.modules has a cycle among %s: remove one of these uses or merge modules';

        return $cycle === [] ? [] : [sprintf($message, implode(', ', $cycle))];
    }

    /**
     * @param array<string, list<string>> $modules
     *
     * @return array<int, string> a line for each module of the map that is not a namespace right under the prefix of
     *     the code, such as `App\Users`: the rules take the first one for the root of the modules
     */
    private static function foreign(ComposerManifest $composer, array $modules): array
    {
        $roots = array_keys($composer->sourceFolders('autoload'));
        $holds = static fn(string $module, string $root): bool => $root !== ''
            && preg_match('/^' . preg_quote($root, '/') . '\w+$/', $module) === 1;
        $under = static fn(string $module): bool => array_any(
            $roots,
            static fn(string $root): bool => $holds($module, $root),
        );
        $line = 'PHPStan settings: orbel.modules names %s, which is not a namespace right under the prefix of the code';

        return array_map(
            static fn(string $module): string => sprintf($line, $module),
            array_filter(array_keys($modules), static fn(string $module): bool => !$under($module)),
        );
    }

    /**
     * @param array<string, list<string>> $modules
     *
     * @return array<int, string> a line for each module of the code that the map does not list
     *
     * @throws FilesystemException when a folder of code cannot be listed
     */
    private function unlisted(ComposerManifest $composer, array $modules): array
    {
        $line = 'PHPStan settings: orbel.modules does not list %s: name each module with the modules it may use';
        $missing = array_diff(array_unique($this->modulesOf($composer)), array_keys($modules));

        return array_map(static fn(string $module): string => sprintf($line, $module), $missing);
    }

    /**
     * The modules of the code: each folder right in a PSR-4 folder of a prefix of `autoload`, in `autoload` or in
     * `autoload-dev`, and the namespace right under it of a deeper prefix of `autoload-dev`, such as `App\Fakes` for
     * `App\Fakes\Payments\`.
     *
     * @return list<string>
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    private function modulesOf(ComposerManifest $composer): array
    {
        $roots = array_diff(array_keys($composer->sourceFolders('autoload')), ['']);
        $of = fn(string $section): array => $this->modulesOfSection($composer->sourceFolders($section), $roots);

        return array_merge(...array_map($of, ComposerManifest::SECTIONS));
    }

    /**
     * @param array<string, list<string>> $sources the PSR-4 prefixes of a section, with their folders
     * @param array<string> $roots the prefixes of `autoload`
     *
     * @return list<string>
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    private function modulesOfSection(array $sources, array $roots): array
    {
        $modules = [];

        foreach ($sources as $prefix => $folders) {
            $modules[] = $this->modulesOfPrefix($roots, $prefix, $folders);
        }

        return array_merge(...$modules);
    }

    /**
     * @param array<string> $roots the prefixes of `autoload`
     * @param list<string> $folders
     *
     * @return list<string>
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    private function modulesOfPrefix(array $roots, string $prefix, array $folders): array
    {
        if (in_array($prefix, $roots, true)) {
            return $this->modulesIn($prefix, $folders);
        }

        $root = array_find($roots, static fn(string $root): bool => str_starts_with($prefix, $root));

        return $root === null ? [] : [$root . explode('\\', substr($prefix, strlen($root)))[0]];
    }

    /**
     * @param list<string> $folders
     *
     * @return list<string> the modules of the prefix: a folder right in one of its folders in the code of the project
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    private function modulesIn(string $prefix, array $folders): array
    {
        $inCode = array_filter($folders, AutoloadSettings::isInCode(...));
        $paths = array_map(fn(string $folder): string => $this->code->basePath . '/' . $folder, $inCode);
        $listed = array_filter($paths, static fn(string $path): bool => is_dir($path));
        $names = array_merge(...array_map(Folders::subfolders(...), $listed));

        return array_map(static fn(string $name): string => $prefix . $name, $names);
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
