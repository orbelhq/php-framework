<?php

declare(strict_types=1);

namespace Orbel\Persistence\Mapping;

use LogicException;
use Orbel\Domain\AggregateRoot;
use Orbel\Domain\ListOf;
use Orbel\Domain\ValueObject;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/** @internal */
final class Mappings
{
    /** @var array<class-string, Mapping> as many as the project has classes to store or to show */
    private array $known = [];

    /** @param class-string $class */
    public function of(string $class): Mapping
    {
        return $this->known[$class] ??= $this->read(new ReflectionClass($class));
    }

    /** @param class-string $class */
    public static function name(string $class): string
    {
        return self::column((string) preg_replace('/View\z/', '', new ReflectionClass($class)->getShortName()));
    }

    /** @param ReflectionClass<object> $class */
    private function read(ReflectionClass $class): Mapping
    {
        $name = self::name($class->getName());
        $parts = [];
        $lists = [];

        foreach (self::fields($class) as $field => $parameter) {
            $column = self::column($field);

            if (self::type($parameter) === 'array') {
                $item = self::item($parameter);
                $item->refuseColumns('position', "{$name}_id");
                $lists[$field] = new ListMapping("{$name}_{$column}", "{$name}_id", $item);
            } else {
                $parts[$field] = self::part($parameter, $column);
            }
        }

        $mapping = self::shape($class, $parts, $lists);

        if ($class->isSubclassOf(AggregateRoot::class)) {
            $mapping->refuseColumns('version');
        }

        return $mapping;
    }

    /**
     * @param ReflectionClass<covariant object> $class
     * @param array<string, FieldMapping> $parts
     * @param array<string, ListMapping> $lists
     */
    private static function shape(ReflectionClass $class, array $parts, array $lists = []): Mapping
    {
        if ($parts === []) {
            throw new LogicException(
                "{$class->getName()} has no field in its constructor, so the kernel cannot store or show it (D1).",
            );
        }

        return new Mapping($class, $parts, $lists);
    }

    private static function item(ReflectionParameter $list): Mapping
    {
        $attributes = $list->getAttributes(ListOf::class);

        if ($attributes === []) {
            throw new LogicException(
                self::nameOf($list) . ' is a list. Say what it holds, such as #[ListOf(OrderLine::class)] (E6).',
            );
        }

        $class = new ReflectionClass($attributes[0]->newInstance()->type);
        $parts = [];

        foreach (self::fields($class) as $field => $parameter) {
            $parts[$field] = self::part($parameter, self::column($field));
        }

        return self::shape($class, $parts);
    }

    private static function part(ReflectionParameter $field, string $column): FieldMapping
    {
        $type = self::type($field);
        $isOptional = $field->getType()?->allowsNull() === true;

        return match (true) {
            ColumnMapping::accepts($type) => new ColumnMapping($column, $type, $isOptional),
            is_subclass_of($type, ValueObject::class) => new EmbeddedMapping(self::group($type, $column), $isOptional),
            default => throw self::refusal($field),
        };
    }

    /** @param class-string<ValueObject> $value */
    private static function group(string $value, string $column): Mapping
    {
        $class = new ReflectionClass($value);
        $fields = self::fields($class);
        $parts = [];

        foreach ($fields as $name => $field) {
            $parts[$name] = count($fields) === 1
                ? new ColumnMapping($column, self::simple($field), false)
                : self::inside($field, "{$column}_" . self::column($name));
        }

        return self::shape($class, $parts);
    }

    /** A value holds simple fields, or values of one field: never more, so that it cannot hold itself. */
    private static function inside(ReflectionParameter $field, string $column): FieldMapping
    {
        $type = self::type($field);
        $isValue = is_subclass_of($type, ValueObject::class) && count(self::fields(new ReflectionClass($type))) === 1;

        if ($field->getPosition() === 0) {
            self::refuseEmpty($field);
        }

        return $isValue || ColumnMapping::accepts($type) ? self::part($field, $column) : throw self::refusal($field);
    }

    private static function simple(ReflectionParameter $field): string
    {
        self::refuseEmpty($field);
        $type = self::type($field);

        return ColumnMapping::accepts($type) ? $type : throw self::refusal($field);
    }

    private static function refuseEmpty(ReflectionParameter $first): void
    {
        if ($first->getType()?->allowsNull() === true) {
            throw new LogicException(
                self::nameOf($first) . ' is the first field of its value, '
                . 'so it is never empty: an empty column says that there is no value (C27).',
            );
        }
    }

    /**
     * @param ReflectionClass<covariant object> $class
     * @return array<string, ReflectionParameter>
     */
    private static function fields(ReflectionClass $class): array
    {
        $fields = [];

        foreach ($class->getConstructor()?->getParameters() ?? [] as $field) {
            if (!$class->hasProperty($field->getName())) {
                throw new LogicException(
                    self::nameOf($field) . ' is not a property. '
                    . 'Write public or private before it, so that the kernel finds it again (D1).',
                );
            }

            $fields[$field->getName()] = $field;
        }

        return $fields;
    }

    private static function type(ReflectionParameter $field): string
    {
        $type = $field->getType();

        return $type instanceof ReflectionNamedType ? $type->getName() : '';
    }

    private static function column(string $field): string
    {
        return strtolower((string) preg_replace('/(?<!\A)[A-Z]/', '_$0', $field));
    }

    private static function refusal(ReflectionParameter $field): LogicException
    {
        return new LogicException(
            self::nameOf($field) . ' has a type that the kernel does not store. '
            . 'Write a text, an int, a bool, a time, a Number, an enum, an identifier, '
            . 'or a class that extends ValueObject and holds them (D1).',
        );
    }

    private static function nameOf(ReflectionParameter $field): string
    {
        return $field->getDeclaringClass()?->getName() . '::$' . $field->getName();
    }
}
