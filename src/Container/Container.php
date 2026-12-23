<?php

declare(strict_types=1);

namespace Orbel\Container;

use Closure;
use LogicException;
use Override;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;

/**
 * PSR-11 container with autowiring by type. Services are built once per worker and reused.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Container implements ContainerInterface
{
    /** @var array<string, Closure> */
    private array $factories = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @var array<string, true> */
    private array $resolving = [];

    /** @var array<string, true> the ids that `get()` gave */
    private array $used = [];

    /** @var array<string, true> the ids given to `factory()` or `instance()` */
    private array $registered = [];

    /**
     * Sets a service: an object, the class that is built for this id, or a function that builds it.
     *
     * @throws LogicException when the service is in use: what has it would keep it
     */
    public function set(string $id, object|string $service): void
    {
        if (isset($this->used[$id])) {
            throw new LogicException(sprintf('%s is in use: set it before, in bootstrap/ or first in a test.', $id));
        }

        match (true) {
            is_string($service) => $this->factory($id, fn(): mixed => $this->get($service)),
            $service instanceof Closure => $this->factory($id, $service),
            default => $this->instance($id, $service),
        };
    }

    /**
     * @param Closure $factory builds the service at its first use, with those that its parameters name by their type
     */
    public function factory(string $id, Closure $factory): void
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

        $this->used[$id] = true;

        return $this->instances[$id];
    }

    private function resolve(string $id): mixed
    {
        if (isset($this->resolving[$id])) {
            throw new ContainerException(sprintf('Circular dependency while resolving "%s".', $id));
        }

        $this->resolving[$id] = true;

        try {
            return isset($this->factories[$id]) ? $this->call($this->factories[$id]) : $this->autowire($id);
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

    /**
     * Runs a function with the services that its parameters name by their type.
     *
     * @param array<class-string, object> $given those of this call alone, by their class
     */
    public function call(Closure $function, array $given = []): mixed
    {
        $argument = fn(ReflectionParameter $parameter): mixed
            => $given[self::classOf($parameter->getType())] ?? $this->resolveParameter($parameter);

        return $function(...array_map($argument, new ReflectionFunction($function)->getParameters()));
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
     */
    private function serviceOf(ReflectionParameter $parameter): string
    {
        $class = self::classOf($parameter->getType());
        $isLeftOut = $parameter->isDefaultValueAvailable() && !$this->canBuild($class);

        return $isLeftOut ? '' : $class;
    }

    private function canBuild(string $class): bool
    {
        return isset($this->registered[$class])
            || (class_exists($class) && new ReflectionClass($class)->isInstantiable());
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
