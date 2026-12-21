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
    /**
     * @param class-string $model
     *
     * @return array<string, mixed>
     */
    public static function of(string $model): array
    {
        $row = [];

        foreach (self::parameters($model) as $parameter) {
            $type = $parameter->getType();
            $name = $parameter->getName();
            $row[$name] = match ($type instanceof ReflectionNamedType ? $type->getName() : 'string') {
                'int' => 1,
                'float' => 9.5,
                'bool' => true,
                'array' => '[]',
                DateTimeImmutable::class => '2026-12-31T10:00:00+00:00',
                'string' => self::text($name),
                default => self::firstCase($type instanceof ReflectionNamedType ? $type->getName() : ''),
            };
        }

        return $row;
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
        foreach (self::parameters($model) as $parameter) {
            if ($parameter->allowsNull()) {
                $row[$parameter->getName()] = null;
            }
        }

        return $row;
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
