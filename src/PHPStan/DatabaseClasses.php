<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionProperty;

/**
 * Finds the classes that reach a database without a name that {@see Storage} knows: one that extends such a class, or
 * one of a library that takes, keeps or gives a value of it, such as a wrapper of PDO.
 */
final readonly class DatabaseClasses
{
    public function __construct(private ReflectionProvider $classes) {}

    public function has(string $name): bool
    {
        if (!$this->classes->hasClass($name)) {
            return Storage::gives($name);
        }

        $class = $this->classes->getClass($name);
        $names = [$name, ...$class->getParentClassesNames(), ...array_keys($class->getInterfaces())];

        return array_any($names, Storage::gives(...)) || (self::isOfLibrary($class) && self::handles($class));
    }

    private static function isOfLibrary(ClassReflection $class): bool
    {
        $isInVendor = preg_match('#[/\\\\]vendor[/\\\\]#', $class->getFileName() ?? '') === 1;

        return $isInVendor && !Role::isTechnical($class->getName());
    }

    /**
     * Whether the types that the class declares name the storage.
     */
    private static function handles(ClassReflection $class): bool
    {
        $native = $class->getNativeReflection();
        $types = array_map(static fn(ReflectionProperty $one): string
            => (string) $one->getType(), $native->getProperties());

        foreach ($native->getMethods() as $method) {
            $types[] = (string) $method->getReturnType();
            array_push($types, ...array_map(static fn($one): string
                => (string) $one->getType(), $method->getParameters()));
        }

        preg_match_all('/[\w\\\\]+/', implode('|', $types), $names);

        return array_any($names[0], Storage::gives(...));
    }
}
