<?php

declare(strict_types=1);

namespace Orbel\Routing;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use Orbel\Data\Fake;
use Orbel\Data\Hydrator;
use Orbel\Http\Json;
use Orbel\Http\Paginated;
use Orbel\Http\Resource;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use stdClass;
use Throwable;

/**
 * The JSON schema of what an action returns, read from its return type: `UserResource`, or `Paginated` with
 * `@return Paginated<UserResource>`. The resource renders a sample of its model, built from the model's
 * constructor; the schema and its example come from that sample.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ResponseSchema
{
    /** The problem details that every error answers (RFC 9457); `errors` comes with a 422. */
    public const array PROBLEM = [
        'type' => 'object',
        'required' => ['type', 'title', 'status'],
        'properties' => [
            'type' => ['type' => 'string', 'examples' => ['about:blank']],
            'title' => ['type' => 'string', 'examples' => ['Unprocessable Content']],
            'status' => ['type' => 'integer', 'examples' => [422]],
            'detail' => ['type' => 'string', 'examples' => ['The request is invalid.']],
            'errors' => [
                'type' => 'object',
                'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']],
                'examples' => [['email' => ['The email field is required.']]],
            ],
        ],
    ];

    /**
     * @param Closure|array{class-string, string} $handler
     *
     * @return array<string, mixed>|null the schema of the response body, or null when it cannot be known
     */
    public static function of(Closure|array $handler): ?array
    {
        if ($handler instanceof Closure) {
            return null;
        }

        $method = new ReflectionMethod($handler[0], $handler[1]);
        $type = $method->getReturnType();
        $name = $type instanceof ReflectionNamedType ? $type->getName() : '';

        if ($name === Paginated::class) {
            preg_match('/@return\s+Paginated<\\\\?([\w\\\\]+)>/', (string) $method->getDocComment(), $match);
            $item = self::resource(self::resolve($match[1] ?? '', $method->getDeclaringClass()));

            return $item === null ? null : self::envelope(['type' => 'array', 'items' => $item], true);
        }

        $item = self::resource($name);

        return $item === null ? null : self::envelope($item, false);
    }

    /**
     * The schema of the rows that `Router::resource()` answers: their `id` and the fields of their rules.
     *
     * @param array<string, string> $rules
     *
     * @return array<string, mixed>
     */
    public static function rows(array $rules, bool $paginated): array
    {
        $fields = OpenApi::body($rules);
        $row = [
            'type' => 'object',
            'required' => ['id', ...(array) ($fields['required'] ?? [])],
            'properties' => ['id' => ['type' => 'integer']] + (array) $fields['properties'],
        ];

        return self::envelope($paginated ? ['type' => 'array', 'items' => $row] : $row, $paginated);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function envelope(array $data, bool $paginated): array
    {
        $properties = ['data' => $data];

        if ($paginated) {
            $counts = array_fill_keys(['page', 'per_page', 'total', 'last_page'], ['type' => 'integer']);
            $properties['meta'] = ['type' => 'object', 'properties' => $counts];
        }

        return ['type' => 'object', 'properties' => $properties];
    }

    /**
     * @param class-string|string $class
     *
     * @return array<string, mixed>|null
     */
    private static function resource(string $class): ?array
    {
        if (!is_subclass_of($class, Resource::class)) {
            return null;
        }

        $model = self::model($class);
        $sample = self::render($class, $model, false);

        if ($sample === null) {
            return null;
        }

        return self::nullable(self::schema($sample), self::render($class, $model, true)) + ['examples' => [$sample]];
    }

    /**
     * The JSON of the resource for a sample model, with `null` in the nullable fields of the model when asked.
     *
     * @param class-string<Resource<object>> $class
     * @param class-string $model
     */
    private static function render(string $class, string $model, bool $nulls): mixed
    {
        try {
            $resource = $class::make(Hydrator::hydrate($model, self::sample($model, $nulls)));

            return Json::decode(Json::encode($resource->toArray()));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Adds `null` to the type of each field that the resource renders as `null` when its model allows it.
     *
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function nullable(array $schema, mixed $empty): array
    {
        $properties = $schema['properties'] ?? null;

        if (!is_array($properties) || !is_array($empty)) {
            return $schema;
        }

        foreach ($properties as $key => $field) {
            $type = is_array($field) ? $field['type'] ?? 'null' : 'null';

            if ($type !== 'null' && array_key_exists($key, $empty) && $empty[$key] === null) {
                $properties[$key] = ['type' => [$type, 'null']] + (array) $field;
            }
        }

        $schema['properties'] = $properties;

        return $schema;
    }

    /**
     * The model of a resource, named in `@extends Resource<User>`, or the resource name without `Resource`.
     *
     * @param class-string $class
     *
     * @return class-string
     */
    private static function model(string $class): string
    {
        $resource = new ReflectionClass($class);
        $comment = (string) $resource->getDocComment();
        preg_match('/@extends\s+\\\\?(?:[\w\\\\]+\\\\)?Resource<\\\\?([\w\\\\]+)>/', $comment, $match);
        $name = $match[1] ?? substr($resource->getShortName(), 0, -strlen('Resource'));
        $model = self::resolve($name, $resource);

        return class_exists($model) ? $model : stdClass::class;
    }

    /**
     * @param ReflectionClass<object> $context
     */
    private static function resolve(string $name, ReflectionClass $context): string
    {
        $sibling = $context->getNamespaceName() . '\\' . $name;

        return class_exists($sibling) ? $sibling : $name;
    }

    /**
     * A sample text: a person for `name`, an address for `email`, else the field name, such as `Title`.
     */
    private static function text(string $name, Fake $fake): string
    {
        return match (true) {
            str_contains($name, 'email') => $fake->email(),
            str_contains($name, 'name') => $fake->name(),
            default => ucfirst(str_replace('_', ' ', $name)),
        };
    }

    /**
     * @param class-string $model
     *
     * @return array<string, mixed>
     */
    private static function sample(string $model, bool $nulls): array
    {
        $fake = new Fake();
        $row = [];

        foreach (new ReflectionClass($model)->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $name = $parameter->getName();

            if ($nulls && $parameter->allowsNull()) {
                $row[$name] = null;

                continue;
            }

            $row[$name] = match ($type instanceof ReflectionNamedType ? $type->getName() : 'string') {
                'int' => 1,
                'float' => 9.5,
                'bool' => true,
                'array' => '[]',
                DateTimeImmutable::class => '2026-12-31T10:00:00+00:00',
                'string' => self::text($name, $fake),
                default => self::firstCase($type instanceof ReflectionNamedType ? $type->getName() : ''),
            };
        }

        return $row;
    }

    private static function firstCase(string $enum): int|string|null
    {
        return is_subclass_of($enum, BackedEnum::class) ? ($enum::cases()[0] ?? null)?->value : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function schema(mixed $value): array
    {
        return match (true) {
            is_int($value) => ['type' => 'integer'],
            is_float($value) => ['type' => 'number'],
            is_bool($value) => ['type' => 'boolean'],
            is_string($value) => ['type' => 'string'],
            is_array($value) && array_is_list($value) => ['type' => 'array'],
            is_array($value) => ['type' => 'object', 'properties' => array_map(self::schema(...), $value)],
            default => ['type' => 'null'],
        };
    }
}
