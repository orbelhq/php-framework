<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use FilesystemIterator;
use LogicException;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\RouteFile;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/** @internal */
final readonly class ProjectFolder
{
    private const string PHP_FILE = '~^(/\w+)+\.php$~';

    public function __construct(public string $root) {}

    /** @return list<RouteFile> none in a project that has just been created */
    public function routeFiles(): array
    {
        if (!is_dir("{$this->root}/src")) {
            throw new LogicException("{$this->root} has no folder src. Start from the root of a project (L23).");
        }

        $folders = glob("{$this->root}/src/*/EntryPoints", GLOB_ONLYDIR);
        $files = array_merge(...array_map(self::files(...), $folders === false ? [] : $folders));
        $isRoutes = static fn(string $file): bool => str_ends_with($file, 'Routes.php');

        return array_map(self::read(...), array_values(array_filter($files, $isRoutes)));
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
        $found = array_values(array_filter(
            self::classesIn("{$sources}{$domain}/Infrastructure"),
            static fn(string $one): bool => is_subclass_of($one, $contract) && !new ReflectionClass($one)->isAbstract(),
        ));

        return match (count($found)) {
            1 => $found[0],
            0 => throw new LogicException("No class of src/{$domain}/Infrastructure implements {$contract} (I4)."),
            default => throw new LogicException(implode(' and ', $found) . " implement {$contract}. Keep one (I4)."),
        };
    }

    /**
     * The class of the application, in any domain, that has this short name.
     *
     * @return class-string
     */
    public function action(string $name): string
    {
        $isIt = static fn(string $class): bool
            => basename(strtr($class, '\\', '/')) === $name && method_exists($class, 'run');
        $found = array_values(array_filter($this->classesOf('Application'), $isIt));

        return match (count($found)) {
            1 => $found[0],
            0 => throw new LogicException("No domain has an action {$name} in its folder Application (L26)."),
            default => throw new LogicException(implode(' and ', $found) . ' have the same name. Rename one (L26).'),
        };
    }

    /** @return list<class-string> the ones of the entry points are not here, because their files run */
    public function classes(): array
    {
        return array_merge(...array_map($this->classesOf(...), ['Domain', 'Application', 'Infrastructure']));
    }

    /** @return list<class-string> */
    private function classesOf(string $layer): array
    {
        $folders = glob("{$this->root}/src/*/{$layer}", GLOB_ONLYDIR);

        return array_merge(...array_map(self::classesIn(...), $folders === false ? [] : $folders));
    }

    /** Whether a file names this class of the core, in one of the forms of `use` or by its full name. */
    public function calls(string $folder, string $name): bool
    {
        $alone = "Orbel\\\\{$folder}\\\\{$name}\\b";
        $inAGroup = "Orbel\\\\(?:{$folder}\\\\)?\\{[^}]*\\b{$name}\\b";
        $byItsFolder = "Orbel\\\\{$folder}\\s*(?:as\\s+\\w+\\s*)?[;,].*\\w\\\\{$name}\\b";

        return array_any(
            self::files("{$this->root}/src"),
            static fn(string $file): bool
                => preg_match("/{$alone}|{$inAGroup}|{$byItsFolder}/is", php_strip_whitespace($file)) === 1,
        );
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

    /** @return list<class-string> */
    private static function classesIn(string $layer): array
    {
        return array_values(array_filter(
            array_map(self::declaredBy(...), self::files($layer)),
            static fn(string $name): bool => class_exists($name) || interface_exists($name, false),
        ));
    }

    /** Another file, such as a template or functions, would run if PHP looked for a class in it. */
    private static function declaredBy(string $file): string
    {
        $code = php_strip_whitespace($file);
        $name = basename($file, '.php');
        preg_match('/\bnamespace\s+([\w\\\\]+)/', $code, $namespace);

        return match (true) {
            preg_match("/\b(class|interface|enum)\s+{$name}\b/", $code) !== 1 => '',
            $namespace === [] => $name,
            default => "{$namespace[1]}\\{$name}",
        };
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

    private static function read(string $file): RouteFile
    {
        return RouteCollector::in(static fn(): mixed => require $file, $file);
    }
}
