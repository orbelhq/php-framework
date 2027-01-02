<?php

declare(strict_types=1);

namespace Orbel\Composition\Container;

use ArrayIterator;
use ArrayObject;
use DateTime;
use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use SplDoublyLinkedList;
use SplFixedArray;
use SplHeap;
use SplObjectStorage;
use SplPriorityQueue;
use stdClass;
use WeakMap;

/**
 * Nothing of a request stays in an object that serves the next one (I3).
 *
 * @internal
 */
final readonly class StateCheck
{
    /** The classes of PHP that a program fills or changes. */
    private const array CHANGING = [
        ArrayIterator::class,
        ArrayObject::class,
        DateTime::class,
        SplDoublyLinkedList::class,
        SplFixedArray::class,
        SplHeap::class,
        SplObjectStorage::class,
        SplPriorityQueue::class,
        stdClass::class,
        WeakMap::class,
    ];

    public function __construct(private ProjectFolder $project) {}

    /** @param ReflectionClass<object> $class */
    public function checkClass(ReflectionClass $class): void
    {
        $changing = array_find(self::properties($class), self::changes(...));

        if ($changing !== null) {
            throw new LogicException(
                "{$changing->class} would keep \${$changing->getName()} from one request to the next. "
                . $this->adviceFor($changing->getDeclaringClass(), 'Make its class readonly (I3).'),
            );
        }

        if (self::isChangingInPhp($class)) {
            throw new LogicException(
                "{$class->getName()} extends a class of PHP that can change from one request to the next. "
                . 'Create it in the method that uses it (I3).',
            );
        }

        array_map($this->refuseStaticVariables(...), self::methods($class));
    }

    /** @param list<object> $received the ones of its constructor, that are already checked */
    public function checkValues(object $built, array $received): void
    {
        foreach (get_mangled_object_vars($built) as $name => $value) {
            if (is_object($value) && !in_array($value, $received, true)) {
                // PHP writes the class of a private property before its name.
                $field = array_last(explode("\0", $name));
                $this->checkValue($built::class . "::\${$field}", new ReflectionClass($value));
            }
        }
    }

    /**
     * A project cannot correct the class of a library, so nothing is said about it.
     *
     * @param ReflectionClass<object> $class
     */
    private function checkValue(string $holder, ReflectionClass $class): void
    {
        if ($this->project->holds($class)) {
            $this->checkClass($class);
        } elseif (self::isChangingInPhp($class)) {
            throw new LogicException(
                "{$holder} holds an object of {$class->getName()}, that can change from one request to the next. "
                . 'Create it in the method that uses it (I3).',
            );
        }
    }

    /** @param ReflectionClass<object> $class */
    private static function isChangingInPhp(ReflectionClass $class): bool
    {
        return array_any(self::CHANGING, static fn(string $one): bool => is_a($class->getName(), $one, true));
    }

    private function refuseStaticVariables(ReflectionMethod $method): void
    {
        foreach (array_keys($method->getStaticVariables()) as $variable) {
            throw new LogicException(
                "{$method->class}::{$method->name}() would keep \${$variable} from one request to the next. "
                . $this->adviceFor($method->getDeclaringClass(), 'Use a variable that is not static (I3).'),
            );
        }
    }

    /** @param ReflectionClass<object> $class */
    private function adviceFor(ReflectionClass $class, string $ofTheProject): string
    {
        return $this->project->holds($class)
            ? $ofTheProject
            : 'It is the class of a library: create it in the constructor of a class of Infrastructure (I3).';
    }

    private static function changes(ReflectionProperty $property): bool
    {
        return !$property->isReadOnly() && !$property->isVirtual();
    }

    /**
     * PHP does not give the private ones of a parent.
     *
     * @param ReflectionClass<object> $class
     * @return list<ReflectionProperty>
     */
    private static function properties(ReflectionClass $class): array
    {
        $parent = $class->getParentClass();

        return [...$class->getProperties(), ...($parent === false ? [] : self::properties($parent))];
    }

    /**
     * Those that a child replaces too: it can call them.
     *
     * @param ReflectionClass<object> $class
     * @return list<ReflectionMethod>
     */
    private static function methods(ReflectionClass $class): array
    {
        $parent = $class->getParentClass();
        $hooks = array_map(
            static fn(ReflectionProperty $property): array => array_values($property->getHooks()),
            $class->getProperties(),
        );

        return array_merge($class->getMethods(), $parent === false ? [] : self::methods($parent), ...$hooks);
    }
}
