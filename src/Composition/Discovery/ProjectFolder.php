<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery;

use LogicException;
use Orbel\Domain\ShortName;
use Orbel\Security\Guard;
use ReflectionClass;

/** @internal */
final readonly class ProjectFolder
{
    private SourceFiles $sources;

    public function __construct(public string $root)
    {
        $this->sources = new SourceFiles($root);
    }

    /** @return list<class-string> what the aggregates of each domain can record */
    public function events(): array
    {
        return $this->classesOf('Domain/Events');
    }

    /**
     * The class that does what an interface says: the only one, in the infrastructure of its domain.
     *
     * @param class-string $contract
     * @return class-string
     */
    public function implementation(string $contract): string
    {
        $found = $this->implementations($contract);
        $folder = "src/{$this->domainOf($contract)}/Infrastructure";

        return match (count($found)) {
            1 => $found[0],
            0 => throw new LogicException("No class of {$folder} implements {$contract} (I4)."),
            default => throw new LogicException(
                implode(' and ', $found) . " implement {$contract}. Keep one, or say which one serves in "
                . "{$folder}/Bindings.php: Bind::interface(" . ShortName::of($contract) . '::class)->to(…); (I4).',
            ),
        };
    }

    /**
     * @param class-string $contract
     * @return list<class-string>
     */
    public function implementations(string $contract): array
    {
        $domain = $this->domainOf($contract) ?? throw new LogicException(
            "{$contract} is not in {$this->sources->folder}, so the core does not know which class to build (I4).",
        );

        return array_values(array_filter(
            self::classesIn(SourceFiles::in("{$this->sources->folder}{$domain}/Infrastructure")),
            static fn(string $one): bool => is_subclass_of($one, $contract) && !new ReflectionClass($one)->isAbstract(),
        ));
    }

    /** @return array<string, string> by domain: most of them have none */
    public function bindingFiles(): array
    {
        $files = array_filter(
            $this->sources->ofLayer('Infrastructure'),
            fn(string $file): bool
                => str_ends_with($file, "/{$this->sources->domainOf($file)}/Infrastructure/Bindings.php"),
        );

        return array_combine(array_map($this->sources->domainOf(...), $files), $files);
    }

    /**
     * The class of the application, in any domain, that has this short name.
     *
     * @param list<class-string> $others the ones that a package adds
     * @return class-string
     */
    public function action(string $name, array $others = []): string
    {
        $isIt = static fn(string $class): bool
            => ShortName::of($class) === $name && method_exists($class, 'run');
        $found = array_values(array_filter([...$this->classesOf('Application'), ...$others], $isIt));

        return match (count($found)) {
            1 => $found[0],
            0 => throw new LogicException("No domain has an action {$name} in its folder Application (L26)."),
            default => throw new LogicException(implode(' and ', $found) . ' have the same name. Rename one (L26).'),
        };
    }

    /**
     * @template T of object
     * @param class-string<T> $contract of the core
     * @param string $rule the one that asks for a single class
     * @return ?class-string<T> null when the project does not write it
     */
    public function ownClassOf(string $contract, string $rule): ?string
    {
        $found = $this->infrastructureOf($contract);

        return count($found) < 2 ? array_first($found) : throw new LogicException(
            implode(' and ', $found) . ' implement ' . ShortName::of($contract) . ". Keep one ({$rule}).",
        );
    }

    /**
     * @template T of object
     * @param class-string<T> $contract of the core
     * @return list<class-string<T>>
     */
    public function infrastructureOf(string $contract): array
    {
        return array_values(array_filter(
            $this->classesOf('Infrastructure'),
            static fn(string $one): bool => is_subclass_of($one, $contract) && !new ReflectionClass($one)->isAbstract(),
        ));
    }

    /** @return list<class-string<Guard>> */
    public function guards(): array
    {
        return array_values(array_filter(
            $this->classes(),
            static fn(string $one): bool => is_subclass_of($one, Guard::class)
                && !new ReflectionClass($one)->isAbstract(),
        ));
    }

    /** @return list<class-string> the ones of the entry points are not here, because their files run */
    public function classes(): array
    {
        return array_merge(...array_map($this->classesOf(...), ['Domain', 'Application', 'Infrastructure']));
    }

    /** @return list<class-string> */
    private function classesOf(string $layer): array
    {
        return self::classesIn($this->sources->ofLayer($layer));
    }

    /** Whether a file names this class of the core, in one of the forms of `use` or by its full name. */
    public function calls(string $folder, string $name): bool
    {
        $pattern = self::patternOf([...explode('\\', $folder), $name]);

        return array_any(
            SourceFiles::in($this->sources->folder),
            static fn(string $file): bool => preg_match($pattern, php_strip_whitespace($file)) === 1,
        );
    }

    /** @param list<string> $path such as `['Security', 'Crypt']` */
    private static function patternOf(array $path): string
    {
        $forms = [self::importOf($path)];

        foreach (range(1, count($path) - 1) as $depth) {
            $folder = self::importOf(array_slice($path, 0, $depth));
            $rest = implode('\\\\', array_slice($path, $depth));
            $forms[] = "{$folder}\\s*(?:as\\s+\\w+\\s*)?[;,}].*\\w\\\\{$rest}";
        }

        return '/(?:' . implode('|', $forms) . ')\\b(?!\\\\)/is';
    }

    /** @param list<string> $path of a class or of a folder, that a file imports alone or in a group */
    private static function importOf(array $path): string
    {
        $forms = [implode('\\\\', ['Orbel', ...$path])];

        foreach (array_keys($path) as $depth) {
            $outside = implode('\\\\', ['Orbel', ...array_slice($path, 0, $depth)]);
            $forms[] = "{$outside}\\\\\\{[^}]*\\b" . implode('\\\\', array_slice($path, $depth));
        }

        return '(?:' . implode('|', $forms) . ')';
    }

    /**
     * @param class-string $class
     * @return ?string null when the project does not hold it
     */
    public function domainOf(string $class): ?string
    {
        $file = (string) new ReflectionClass($class)->getFileName();

        return $this->sources->holds($file) ? $this->sources->domainOf($file) : null;
    }

    /** @param ReflectionClass<object> $class */
    public function holds(ReflectionClass $class): bool
    {
        return $this->sources->holds((string) $class->getFileName());
    }

    /**
     * @param list<string> $files
     * @return list<class-string>
     */
    private static function classesIn(array $files): array
    {
        return array_values(array_filter(
            array_map(SourceFiles::classIn(...), $files),
            static fn(string $name): bool => class_exists($name) || interface_exists($name, false),
        ));
    }
}
