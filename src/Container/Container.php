<?php

declare(strict_types=1);

namespace Orbel\Container;

use Closure;
use Override;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;

/**
 * PSR-11 container with autowiring by type. Services are built once per worker and reused.
 */
final class Container implements ContainerInterface
{
    /** @var array<string, Closure(self): mixed> */
    private array $factories = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @var array<string, true> */
    private array $resolving = [];

    /** @var array<string, true> the ids given to `set()` or `instance()` */
    private array $registered = [];

    /**
     * @param Closure(self): mixed $factory
     */
    public function set(string $id, Closure $factory): void
    {
        $this->factories[$id] = $factory;
        $this->registered[$id] = true;
        unset($this->instances[$id]);
    }

    public function instance(string $id, mixed $service): void
    {
        $this->instances[$id] = $service;
        $this->registered[$id] = true;
    }

    /**
     * Whether the id was given to `set()` or `instance()`: `has()` is also true for any class that exists, and a
     * class that was autowired stays unbound.
     */
    public function bound(string $id): bool
    {
        return isset($this->registered[$id]);
    }

    /**
     * Whether the service exists already: `get()` answers it without calling a factory.
     */
    public function built(string $id): bool
    {
        return isset($this->instances[$id]);
    }

    #[Override]
    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->factories[$id]) || class_exists($id);
    }

    #[Override]
    public function get(string $id): mixed
    {
        if (!array_key_exists($id, $this->instances)) {
            $this->instances[$id] = $this->resolve($id);
        }

        return $this->instances[$id];
    }

    private function resolve(string $id): mixed
    {
        if (isset($this->resolving[$id])) {
            throw new ContainerException(sprintf('Circular dependency while resolving "%s".', $id));
        }

        $this->resolving[$id] = true;

        try {
            return isset($this->factories[$id]) ? ($this->factories[$id])($this) : $this->autowire($id);
        } finally {
            unset($this->resolving[$id]);
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function make(string $class): object
    {
        $service = $this->get($class);

        if (!$service instanceof $class) {
            throw new ContainerException(sprintf('Service "%s" is not an instance of that class.', $class));
        }

        return $service;
    }

    private function autowire(string $id): object
    {
        $class = self::instantiable($id);
        $parameters = $class->getConstructor()?->getParameters() ?? [];

        return $class->newInstanceArgs(array_map($this->resolveParameter(...), $parameters));
    }

    /**
     * @return ReflectionClass<object>
     */
    private static function instantiable(string $id): ReflectionClass
    {
        if (!class_exists($id)) {
            throw new NotFoundException(sprintf('No service or class named "%s".', $id));
        }

        $class = new ReflectionClass($id);

        if (!$class->isInstantiable()) {
            throw new ContainerException(sprintf('"%s" cannot be instantiated; register a factory for it.', $id));
        }

        return $class;
    }

    private function resolveParameter(ReflectionParameter $parameter): mixed
    {
        $service = $this->serviceOf($parameter);

        return $service === '' ? self::defaultValue($parameter) : $this->get($service);
    }

    /**
     * The id of the service that a parameter takes, or an empty string when its type is no class, or when it has a
     * default value and the container can build no such service: with an interface `Mailer` that nothing registers,
     * `?Mailer $mailer = null` is null.
     *
     * @internal
     */
    public function serviceOf(ReflectionParameter $parameter): string
    {
        $class = self::classOf($parameter->getType());
        $isLeftOut = $parameter->isDefaultValueAvailable() && !$this->canBuild($class);

        return $isLeftOut ? '' : $class;
    }

    private function canBuild(string $class): bool
    {
        return $this->bound($class) || (class_exists($class) && new ReflectionClass($class)->isInstantiable());
    }

    private static function classOf(?ReflectionType $type): string
    {
        return $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : '';
    }

    private static function defaultValue(ReflectionParameter $parameter): mixed
    {
        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        throw new ContainerException(sprintf(
            'Cannot resolve parameter $%s of %s; register a factory for it.',
            $parameter->getName(),
            $parameter->getDeclaringClass()?->getName() ?? 'a closure',
        ));
    }
}
