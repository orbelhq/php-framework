<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use LogicException;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use ReflectionClass;

/** @internal */
final readonly class ProjectFolder
{
    public function __construct(public string $root) {}

    /** @return list<Route> none in a project that has just been created */
    public function routes(): array
    {
        if (!is_dir("{$this->root}/src")) {
            throw new LogicException("{$this->root} has no folder src. Start from the root of a project (L23).");
        }

        return array_merge(...array_map(self::read(...), self::files("{$this->root}/src/*/Api/*Routes.php")));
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
        $sources = "{$this->root}/src/";

        if (!str_starts_with($file, $sources)) {
            throw new LogicException(
                "{$contract} is not in {$sources}, so the kernel does not know which class to build (I4).",
            );
        }

        $domain = explode('/', substr($file, strlen($sources)))[0];
        $insideOfTheDomain = substr($file, strlen("{$sources}{$domain}"), -strlen('.php'));
        $namespace = substr($contract, 0, -strlen($insideOfTheDomain));
        $found = [];

        foreach (self::files("{$sources}{$domain}/Infrastructure/*.php") as $candidate) {
            $class = "{$namespace}\\Infrastructure\\" . basename($candidate, '.php');
            $found = [...$found, ...(is_subclass_of($class, $contract) ? [$class] : [])];
        }

        return match (count($found)) {
            1 => $found[0],
            0 => throw new LogicException("No class of src/{$domain}/Infrastructure implements {$contract} (I4)."),
            default => throw new LogicException(implode(' and ', $found) . " implement {$contract}. Keep one (I4)."),
        };
    }

    /** @return list<string> */
    private static function files(string $pattern): array
    {
        $files = glob($pattern);

        return $files === false ? [] : $files;
    }

    /** @return non-empty-list<Route> */
    private static function read(string $file): array
    {
        return RouteCollector::in(static fn(): mixed => require $file, $file);
    }
}
