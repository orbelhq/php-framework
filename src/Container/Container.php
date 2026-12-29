<?php

declare(strict_types=1);

namespace Orbel\Container;

use LogicException;
use Orbel\Discovery\ProjectFolder;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;

/** @internal */
final class Container
{
    /** @var array<class-string, true> what is being built, in order */
    private array $open = [];

    /** @param array<class-string, object> $built what the kernel gives to a project */
    public function __construct(private readonly ProjectFolder $project, private array $built) {}

    /** @param class-string $type */
    public function get(string $type): object
    {
        if (isset($this->built[$type])) {
            return $this->built[$type];
        }

        $class = self::inspected(interface_exists($type) ? $this->project->implementation($type) : $type);

        if (isset($this->open[$type])) {
            throw new LogicException(
                'These classes need each other: ' . implode(' > ', [...array_keys($this->open), $type]) . '. '
                . 'Take one of these constructors apart (I2).',
            );
        }

        $this->open[$type] = true;
        $arguments = array_map($this->argument(...), $class->getConstructor()?->getParameters() ?? []);
        unset($this->open[$type]);

        return $this->built[$type] = $class->newInstanceArgs($arguments);
    }

    private function argument(ReflectionParameter $parameter): object
    {
        $type = $parameter->getType();
        $name = $type instanceof ReflectionNamedType ? $type->getName() : '';

        if (!class_exists($name) && !interface_exists($name)) {
            throw new LogicException(
                "{$parameter->getDeclaringClass()?->getName()} asks for \${$parameter->getName()}. "
                . 'A constructor only receives classes and interfaces (I1).',
            );
        }

        return $this->get($name);
    }

    /**
     * @param class-string $name
     * @return ReflectionClass<object>
     */
    private static function inspected(string $name): ReflectionClass
    {
        $class = new ReflectionClass($name);

        if (!$class->isInstantiable() || $class->isInternal() || str_starts_with($name, 'Orbel\\')) {
            throw new LogicException("{$name} cannot be built for a constructor (I1).");
        }

        foreach (self::properties($class) as $property) {
            if (!$property->isReadOnly()) {
                throw new LogicException(
                    "{$name} would keep \${$property->getName()} from one request to the next. "
                    . 'Make its class readonly (I3).',
                );
            }
        }

        return $class;
    }

    /**
     * PHP does not give the private ones of a parent.
     *
     * @param ReflectionClass<object> $class
     * @return list<ReflectionProperty>
     */
    private static function properties(ReflectionClass $class): array
    {
        $properties = [];

        for ($one = $class; $one !== false; $one = $one->getParentClass()) {
            array_push($properties, ...$one->getProperties());
        }

        return $properties;
    }
}
