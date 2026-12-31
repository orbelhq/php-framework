<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use LogicException;
use Orbel\Domain\ShortName;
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
        $file = (string) new ReflectionClass($contract)->getFileName();

        if (!$this->sources->holds($file)) {
            throw new LogicException(
                "{$contract} is not in {$this->sources->folder}, so the core does not know which class to build (I4).",
            );
        }

        $domain = $this->sources->domainOf($file);
        $found = array_values(array_filter(
            self::classesIn(SourceFiles::in("{$this->sources->folder}{$domain}/Infrastructure")),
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
            => ShortName::of($class) === $name && method_exists($class, 'run');
        $found = array_values(array_filter($this->classesOf('Application'), $isIt));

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
        $alone = "Orbel\\\\{$folder}\\\\{$name}\\b";
        $inAGroup = "Orbel\\\\(?:{$folder}\\\\)?\\{[^}]*\\b{$name}\\b";
        $byItsFolder = "Orbel\\\\{$folder}\\s*(?:as\\s+\\w+\\s*)?[;,].*\\w\\\\{$name}\\b";

        return array_any(
            SourceFiles::in($this->sources->folder),
            static fn(string $file): bool
                => preg_match("/{$alone}|{$inAGroup}|{$byItsFolder}/is", php_strip_whitespace($file)) === 1,
        );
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
            array_map(self::declaredBy(...), $files),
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
}
