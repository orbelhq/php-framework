<?php

declare(strict_types=1);

namespace Orbel\Routing;

use InvalidArgumentException;
use Orbel\Data\Page;
use Orbel\Http\Accepted;
use Orbel\Http\Created;
use Orbel\Http\Response;
use Orbel\Validation\Field;
use Orbel\Validation\ListOf;
use Orbel\Validation\Types\TypeNames;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * The JSON schema of what a route answers, read from the properties of its response.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ResponseSchema
{
    /**
     * The schema of the body, `{"data": ...}`; null for a route that answers nothing, or something that no type says.
     *
     * @return array<string, mixed>|null
     *
     * @throws InvalidArgumentException when a property has a type that JSON cannot show
     */
    public static function of(Action $action): ?array
    {
        $class = $action->response();

        if ($class === null) {
            return null;
        }

        $schema = self::fields($class);
        $properties = $action->answer === Page::class
            ? ['data' => ['type' => 'array', 'items' => $schema], 'meta' => ['$ref' => '#/components/schemas/PageMeta']]
            : ['data' => $schema];

        return ['type' => 'object', 'required' => array_keys($properties), 'properties' => $properties];
    }

    /**
     * The status of the success of a route.
     */
    public static function status(Action $action): int
    {
        return match ($action->answer) {
            Created::class => 201,
            Accepted::class => 202,
            'void', 'null' => 204,
            default => 200,
        };
    }

    /**
     * @param class-string<Response<covariant object>> $class
     *
     * @return array<string, mixed>
     */
    private static function fields(string $class): array
    {
        $properties = new ReflectionClass($class)->getProperties(ReflectionProperty::IS_PUBLIC);
        $names = array_map(static fn(ReflectionProperty $property): string => $property->getName(), $properties);
        $schemas = array_map(self::property(...), $properties);

        return ['type' => 'object', 'required' => $names, 'properties' => array_combine($names, $schemas)];
    }

    /**
     * @return array<string, mixed>
     */
    private static function property(ReflectionProperty $property): array
    {
        $type = $property->getType();
        $element = ($property->getAttributes(ListOf::class)[0] ?? null)?->newInstance();
        $schema = $element === null
            ? self::type($type instanceof ReflectionNamedType ? $type->getName() : (string) $type)
            : ['type' => 'array', 'items' => self::type($element->type)];

        return $type?->allowsNull() === true ? Field::orNull($schema) : $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function type(string $name): array
    {
        return is_subclass_of($name, Response::class) ? self::fields($name) : TypeNames::typeOf($name)->schema();
    }
}
