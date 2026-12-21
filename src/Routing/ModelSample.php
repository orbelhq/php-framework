<?php

declare(strict_types=1);

namespace Orbel\Routing;

use BackedEnum;
use DateTimeImmutable;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * A sample row of a model, built from the parameters of its constructor, that a resource renders to show the
 * schema and the example of its JSON.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ModelSample
{
    /** The sample value of a field, by its type; a text and an enum take theirs from the field. */
    private const array SAMPLES = [
        'int' => 1,
        'float' => 9.5,
        'bool' => true,
        'array' => '[]',
        DateTimeImmutable::class => '2026-12-31T10:00:00+00:00',
    ];

    /**
     * @param class-string $model
     *
     * @return array<string, mixed>
     */
    public static function of(string $model): array
    {
        $parameters = self::parameters($model);
        $names = array_map(static fn(ReflectionParameter $parameter): string => $parameter->getName(), $parameters);

        return array_combine($names, array_map(self::sample(...), $parameters));
    }

    /**
     * The row with `null` in each field that the model allows to be null.
     *
     * @param class-string $model
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function blank(string $model, array $row): array
    {
        $allowsNull = static fn(ReflectionParameter $field): bool => $field->allowsNull();
        $nullable = array_filter(self::parameters($model), $allowsNull);
        $names = array_map(static fn(ReflectionParameter $parameter): string => $parameter->getName(), $nullable);

        return array_replace($row, array_fill_keys($names, null));
    }

    private static function sample(ReflectionParameter $parameter): mixed
    {
        $type = self::typeName($parameter);

        $named = $type === 'string' ? self::text($parameter->getName()) : self::firstCase($type);

        return self::SAMPLES[$type] ?? $named;
    }

    /**
     * The name of the type of the parameter; a field of no type or of a union of types is a text.
     */
    private static function typeName(ReflectionParameter $parameter): string
    {
        $type = $parameter->getType();

        return $type instanceof ReflectionNamedType ? $type->getName() : 'string';
    }

    /**
     * @param class-string $model
     *
     * @return list<ReflectionParameter>
     */
    private static function parameters(string $model): array
    {
        return new ReflectionClass($model)->getConstructor()?->getParameters() ?? [];
    }

    private static function firstCase(string $enum): int|string|null
    {
        return is_subclass_of($enum, BackedEnum::class) ? ($enum::cases()[0] ?? null)?->value : null;
    }

    /**
     * A sample text: a person for `name`, an address for `email`, else the field name, such as `Title`.
     */
    private static function text(string $name): string
    {
        return match (true) {
            str_contains($name, 'email') => 'ada@example.com',
            str_contains($name, 'name') => 'Ada Lovelace',
            default => ucfirst(str_replace('_', ' ', $name)),
        };
    }
}
