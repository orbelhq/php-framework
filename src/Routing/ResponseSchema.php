<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use Exception;
use Orbel\Data\Hydrator;
use Orbel\Http\Json;
use Orbel\Http\Paginated;
use Orbel\Http\Resource;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use stdClass;
use TypeError;
use ValueError;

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
            $schema = self::resource(self::resolve($match[1] ?? '', $method->getDeclaringClass()));

            return $schema === null ? null : self::page($schema);
        }

        $schema = self::resource($name);

        return $schema === null ? null : self::one($schema);
    }

    /**
     * The schema of one row that `Router::resource()` answers: its `id` and the fields of its rules.
     *
     * @param array<string, string> $rules
     *
     * @return array<string, mixed>
     */
    public static function row(array $rules): array
    {
        return self::one(self::fields($rules));
    }

    /**
     * The schema of a page of the rows that `Router::resource()` answers.
     *
     * @param array<string, string> $rules
     *
     * @return array<string, mixed>
     */
    public static function rows(array $rules): array
    {
        return self::page(self::fields($rules));
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, mixed>
     */
    private static function fields(array $rules): array
    {
        $fields = OpenApi::body($rules);

        return [
            'type' => 'object',
            'required' => ['id', ...(array) ($fields['required'] ?? [])],
            'properties' => ['id' => ['type' => 'integer']] + (array) $fields['properties'],
        ];
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function one(array $schema): array
    {
        return ['type' => 'object', 'properties' => ['data' => $schema]];
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function page(array $schema): array
    {
        $counts = array_fill_keys(['page', 'per_page', 'total', 'last_page'], ['type' => 'integer']);

        return ['type' => 'object', 'properties' => [
            'data' => ['type' => 'array', 'items' => $schema],
            'meta' => ['type' => 'object', 'properties' => $counts],
        ]];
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
        $row = ModelSample::of($model);
        $sample = self::render($class, $model, $row);

        if ($sample === null) {
            return null;
        }

        $empty = self::render($class, $model, ModelSample::blank($model, $row));

        return self::nullable(self::schema($sample), $empty) + ['examples' => [$sample]];
    }

    /**
     * The JSON of the resource for a model built from the row, or null when the model or the resource refuses the
     * row with an exception, a `TypeError` or a `ValueError`: the schema is then unknown. Any other `Error`, such as a
     * call on `null`, is a bug of the application and goes on.
     *
     * @param class-string<Resource<object>> $class
     * @param class-string $model
     * @param array<string, mixed> $row
     *
     * @return array<array-key, mixed>|null
     */
    private static function render(string $class, string $model, array $row): ?array
    {
        try {
            return Json::decode(Json::encode($class::make(new Hydrator($model)->hydrate($row))->toArray()));
        } catch (Exception|TypeError|ValueError) {
            return null;
        }
    }

    /**
     * Adds `null` to the type of each field that the resource renders as `null` when its model allows it.
     *
     * @param array<string, mixed> $schema
     * @param array<array-key, mixed>|null $empty the JSON of the model with its nullable fields at `null`
     *
     * @return array<string, mixed>
     */
    private static function nullable(array $schema, ?array $empty): array
    {
        $properties = $schema['properties'] ?? null;

        if (!is_array($properties) || $empty === null) {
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
