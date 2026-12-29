<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use FilesystemIterator;
use LogicException;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/** @internal */
final readonly class ProjectFolder
{
    private const string PHP_FILE = '~^(/\w+)+\.php$~';

    public function __construct(public string $root) {}

    /** @return list<Route> none in a project that has just been created */
    public function routes(): array
    {
        if (!is_dir("{$this->root}/src")) {
            throw new LogicException("{$this->root} has no folder src. Start from the root of a project (L23).");
        }

        $folders = glob("{$this->root}/src/*/EntryPoints", GLOB_ONLYDIR);
        $files = array_merge(...array_map(self::files(...), $folders === false ? [] : $folders));
        $isRoutes = static fn(string $file): bool => str_ends_with($file, 'Routes.php');

        return array_merge(...array_map(self::read(...), array_values(array_filter($files, $isRoutes))));
    }

    /**
     * The class that does what an interface says: the only one, in the infrastructure of its domain.
     *
     * @param class-string $contract
     * @return class-string
     */
    public function implementation(string $contract): string
    {
        $file = (string) new ReflectionClass($contract)->getFileName();
        $sources = $this->sources();

        if (!str_starts_with($file, $sources)) {
            throw new LogicException(
                "{$contract} is not in {$sources}, so the core does not know which class to build (I4).",
            );
        }

        $domain = explode('/', substr($file, strlen($sources)))[0];
        $insideOfTheDomain = substr($file, strlen("{$sources}{$domain}"), -strlen('.php'));
        $namespace = substr($contract, 0, -strlen($insideOfTheDomain));
        $found = array_values(array_filter(
            self::classesOfInfrastructure("{$sources}{$domain}", $namespace),
            static fn(string $one): bool => is_subclass_of($one, $contract) && !new ReflectionClass($one)->isAbstract(),
        ));

        return match (count($found)) {
            1 => $found[0],
            0 => throw new LogicException("No class of src/{$domain}/Infrastructure implements {$contract} (I4)."),
            default => throw new LogicException(implode(' and ', $found) . " implement {$contract}. Keep one (I4)."),
        };
    }

    /** @param ReflectionClass<object> $class */
    public function holds(ReflectionClass $class): bool
    {
        return str_starts_with((string) $class->getFileName(), $this->sources());
    }

    private function sources(): string
    {
        return "{$this->root}/src/";
    }

    /** @return list<string> their names: a namespace follows its folder */
    private static function classesOfInfrastructure(string $domain, string $namespace): array
    {
        $files = self::files("{$domain}/Infrastructure");
        // Another file, such as a template, would run if PHP looked for a class in it.
        $isClass = static fn(string $file): bool => preg_match('~/[A-Z]\w*\.php$~', $file) === 1;
        $classFiles = array_filter($files, $isClass);

        return array_map(
            static fn(string $file): string => $namespace
                . strtr(substr($file, strlen($domain), -strlen('.php')), '/', '\\'),
            array_values($classFiles),
        );
    }

    /** @return list<string> the PHP files that no editor hides, also in its folders, always in the same order. */
    private static function files(string $folder): array
    {
        if (!is_dir($folder)) {
            return [];
        }

        $entries = new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS);
        $paths = array_map(strval(...), array_keys(iterator_to_array(new RecursiveIteratorIterator($entries))));
        sort($paths);

        return array_values(array_filter(
            $paths,
            static fn(string $path): bool => preg_match(self::PHP_FILE, substr($path, strlen($folder))) === 1,
        ));
    }

    /** @return non-empty-list<Route> */
    private static function read(string $file): array
    {
        return RouteCollector::in(static fn(): mixed => require $file, $file);
    }
}
