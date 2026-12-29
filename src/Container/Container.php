<?php

declare(strict_types=1);

namespace Orbel\Container;

use LogicException;
use Orbel\Discovery\ProjectFolder;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/** @internal */
final class Container
{
    /** @var array<class-string, true> what is being built, in order */
    private array $open = [];

    private readonly StateCheck $state;

    /** @param array<class-string, object> $built what the core gives to a project */
    public function __construct(private readonly ProjectFolder $project, private array $built)
    {
        $this->state = new StateCheck($project);
    }

    /** @param class-string $type */
    public function get(string $type): object
    {
        if (isset($this->built[$type])) {
            return $this->built[$type];
        }

        if (isset($this->open[$type])) {
            throw new LogicException(
                'These classes need each other: ' . implode(' > ', [...array_keys($this->open), $type]) . '. '
                . 'Take one of these constructors apart (I2).',
            );
        }

        $this->open[$type] = true;
        $object = interface_exists($type) ? $this->get($this->project->implementation($type)) : $this->build($type);
        unset($this->open[$type]);

        return $this->built[$type] = $object;
    }

    /** @param class-string $name */
    private function build(string $name): object
    {
        $class = $this->inspected($name);
        $arguments = array_map($this->argument(...), $class->getConstructor()?->getParameters() ?? []);
        $object = $class->newInstanceArgs($arguments);
        $this->state->checkValues($object, $arguments);

        return $object;
    }

    private function argument(ReflectionParameter $parameter): object
    {
        $type = $parameter->getType();
        $name = $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : '';

        if (class_exists($name) || interface_exists($name)) {
            return $this->get($name);
        }

        throw new LogicException(
            "{$parameter->getDeclaringClass()?->getName()} asks for \${$parameter->getName()}. " . match ($name) {
                '' => 'A constructor only receives classes and interfaces (I1).',
                default => "PHP does not find {$name} (I2).",
            },
        );
    }

    /**
     * @param class-string $name
     * @return ReflectionClass<object>
     */
    private function inspected(string $name): ReflectionClass
    {
        $class = new ReflectionClass($name);

        if (!$class->isInstantiable() || $class->isInternal() || str_starts_with($name, 'Orbel\\')) {
            throw new LogicException("{$name} cannot be built for a constructor (I1).");
        }

        $this->state->checkClass($class);

        return $class;
    }
}
