<?php

declare(strict_types=1);

namespace Orbel\Application;

use ReflectionClass;
use ReflectionMethod;

/**
 * Makes a view, or a value that it shows, by its constructor.
 *
 * @internal
 */
final readonly class ViewConstructor
{
    /** @param array<string, ViewField> $fields */
    private function __construct(public array $fields, private ?ReflectionMethod $method) {}

    /** @param class-string $class */
    public static function of(string $class): self
    {
        $method = new ReflectionClass($class)->getConstructor();
        $received = array_column($method?->getParameters() ?? [], null, 'name');

        return new self(array_map(ViewField::of(...), $received), $method);
    }

    /**
     * The constructor of a value can be private, so `new` would refuse it.
     *
     * @template T of object
     * @param class-string<T> $class
     * @param array<string, mixed> $values
     * @return T
     */
    public function build(string $class, array $values): object
    {
        $object = new ReflectionClass($class)->newInstanceWithoutConstructor();
        $this->method?->invokeArgs($object, $values);

        return $object;
    }
}
