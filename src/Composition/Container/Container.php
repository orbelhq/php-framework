<?php

declare(strict_types=1);

namespace Orbel\Composition\Container;

use Closure;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Composition\Discovery\ProjectFolder;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * @internal
 * @phpstan-type OwnObject Closure(class-string, Closure(class-string): object): object
 */
final class Container
{
    /** @var array<class-string, true> what is being built, in order */
    private array $open = [];

    private readonly StateCheck $state;

    /**
     * @param array<class-string, object> $built what the core gives to a project
     * @param array<class-string, OwnObject> $own what each action receives for itself
     * @param array<class-string, object> $inner what the core calls, such as its actions, and gives to nobody
     * @param ?Bindings $bindings null when nothing chooses between two classes
     */
    public function __construct(
        private readonly ProjectFolder $project,
        private array $built,
        private readonly array $own = [],
        private readonly array $inner = [],
        private readonly ?Bindings $bindings = null,
    ) {
        $this->state = new StateCheck($project);
    }

    /** @param class-string $type */
    public function get(string $type): object
    {
        $known = $this->built[$type] ?? $this->inner[$type] ?? null;

        if ($known !== null) {
            return $known;
        }

        if (isset($this->open[$type])) {
            throw new LogicException(
                'These classes need each other: ' . implode(' > ', [...array_keys($this->open), $type]) . '. '
                . 'Take one of these constructors apart (I2).',
            );
        }

        $this->open[$type] = true;
        $object = interface_exists($type)
            ? $this->get($this->bindings?->classFor($type) ?? $this->project->implementation($type))
            : $this->build($type);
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

        if (isset($this->inner[$name])) {
            throw new LogicException(
                array_key_last($this->open) . " asks for {$name}, that the core keeps for itself (K11).",
            );
        }

        if (isset($this->own[$name])) {
            return $this->own[$name]($this->action($name), $this->get(...));
        }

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
     * @param string $asked what only an action receives
     * @return class-string
     */
    private function action(string $asked): string
    {
        $receiver = array_key_last($this->open);
        $action = array_key_first($this->open);

        if ($receiver !== null && $action !== null && is_a($receiver, $action, true) && self::isAction($action)) {
            return $action;
        }

        throw new LogicException(
            "{$receiver} asks for {$asked}, that only an action receives. Ask for it there (I2).",
        );
    }

    /** What a route calls: its method `run` begins with the caller (E6). */
    private static function isAction(string $class): bool
    {
        $type = method_exists($class, 'run')
            ? array_first(new ReflectionMethod($class, 'run')->getParameters())?->getType()
            : null;

        return $type instanceof ReflectionNamedType && $type->getName() === Caller::class;
    }

    /**
     * @param class-string $name
     * @return ReflectionClass<object>
     */
    private function inspected(string $name): ReflectionClass
    {
        $class = new ReflectionClass($name);

        if (!$class->isInstantiable() || $class->isInternal() || str_starts_with($name, 'Orbel\\')) {
            throw new LogicException(
                "{$name} cannot be built for a constructor (I1). These classes ask for it, in this order: "
                . implode(' > ', array_keys($this->open)) . '.',
            );
        }

        $this->state->checkClass($class);

        return $class;
    }
}
