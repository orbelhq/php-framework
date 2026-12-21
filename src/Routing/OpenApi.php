<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Validation\Rule;
use stdClass;

/**
 * Builds the OpenAPI 3.1 document of the routes: paths, parameters, bodies from the rules, errors.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class OpenApi
{
    private const array PARAMETERS = [
        'int' => ['type' => 'integer'],
        'string' => ['type' => 'string'],
        'slug' => ['type' => 'string', 'pattern' => '^[a-z0-9]+(?:-[a-z0-9]+)*$'],
        'uuid' => ['type' => 'string', 'format' => 'uuid'],
    ];

    private const array PROBLEM = ['$ref' => '#/components/responses/Problem'];

    /** The status and description of the success of a method; any other method answers `200`. */
    private const array SUCCESS = ['POST' => ['201', 'Created'], 'DELETE' => ['204', 'No content']];

    private const array COMPONENTS = [
        'schemas' => ['Problem' => ResponseSchema::PROBLEM],
        'responses' => ['Problem' => [
            'description' => 'An error, as problem details (RFC 9457)',
            'content' => ['application/problem+json' => [
                'schema' => ['$ref' => '#/components/schemas/Problem'],
            ]],
        ]],
    ];

    public function __construct(private VersionPolicy $versions = new VersionPolicy()) {}

    /**
     * @param list<Route> $routes
     *
     * @return array<string, mixed>
     */
    public function document(array $routes, string $title, string $version): array
    {
        $paths = $this->paths($routes);

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => $title, 'version' => $version],
            'paths' => $paths === [] ? new stdClass() : $paths,
            'components' => self::COMPONENTS,
        ];
    }

    /**
     * The JSON schema of everything a route reads: its path parameters and the fields of its rules.
     *
     * @return array<string, mixed>
     */
    public static function inputSchema(Route $route): array
    {
        $schema = FieldSchema::body($route->rules);
        $parameters = array_map(static fn(string $type): array => self::PARAMETERS[$type], $route->pattern->parameters);
        $properties = $parameters + $schema['properties'] + Pagination::parameters($route->handler);
        $required = [...array_keys($parameters), ...$schema['required'] ?? []];

        return ['type' => 'object', 'properties' => $properties === [] ? new stdClass() : $properties]
            + FieldSchema::required($required);
    }

    /**
     * The operations of the routes, by path with its parameters written `{id}`, then by method.
     *
     * @param list<Route> $routes
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function paths(array $routes): array
    {
        $paths = [];

        foreach ($routes as $route) {
            $path = (string) preg_replace('/\{([a-z_][a-z0-9_]*):[a-z]+\}/', '{$1}', $route->path);
            $paths[$path][strtolower($route->method)] = $this->operation($route);
        }

        return $paths;
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(Route $route): array
    {
        $texts = ['summary' => $route->summary, 'description' => $route->description];
        $hasBody = $route->rules !== [] && in_array($route->method, ['POST', 'PUT', 'PATCH'], true);

        return array_filter($texts, static fn(string $text): bool => $text !== '')
            + $this->deprecation($route)
            + self::parameters($route, $hasBody)
            + ($hasBody ? ['requestBody' => self::requestBody($route->rules)] : [])
            + ['responses' => self::responses($route)];
    }

    /**
     * @return array{deprecated?: true}
     */
    private function deprecation(Route $route): array
    {
        return $this->versions->isDeprecated($route->version) ? ['deprecated' => true] : [];
    }

    /**
     * The path parameters, the query fields of the rules when they are no body, then `page` and `per_page` on a
     * paginated list.
     *
     * @return array{parameters?: list<array<string, mixed>>}
     */
    private static function parameters(Route $route, bool $hasBody): array
    {
        $query = $hasBody ? [] : $route->rules;
        $parameters = [
            ...self::pathParameters($route),
            ...self::queryParameters($query),
            ...self::pageParameters($route),
        ];

        return $parameters === [] ? [] : ['parameters' => $parameters];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function pathParameters(Route $route): array
    {
        $types = $route->pattern->parameters;
        $parameter = static fn(string $name, string $type): array => [
            'name' => $name, 'in' => 'path', 'required' => true, 'schema' => self::PARAMETERS[$type],
        ];

        return array_map($parameter, array_keys($types), $types);
    }

    /**
     * @param array<string, string> $query
     *
     * @return list<array<string, mixed>>
     */
    private static function queryParameters(array $query): array
    {
        $parameter = static fn(string $name, string $rule): array => [
            'name' => $name, 'in' => 'query', ...FieldSchema::field($rule),
        ];

        return array_map($parameter, array_keys($query), $query);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function pageParameters(Route $route): array
    {
        $schemas = Pagination::parameters($route->handler);
        $parameter = static fn(string $name, array $schema): array => [
            'name' => $name, 'in' => 'query', 'required' => false, 'schema' => $schema,
        ];

        return array_map($parameter, array_keys($schemas), $schemas);
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, mixed>
     */
    private static function requestBody(array $rules): array
    {
        $type = Rule::takeFiles($rules) ? 'multipart/form-data' : 'application/json';

        return ['required' => true, 'content' => [$type => ['schema' => FieldSchema::body($rules)]]];
    }

    /**
     * The success of the route, with its body unless it has none, then the errors it can answer.
     *
     * @return array<int|string, mixed> status codes as keys
     */
    private static function responses(Route $route): array
    {
        [$status, $description] = self::SUCCESS[$route->method] ?? ['200', 'Success, in the data envelope'];
        $success = ['description' => $description] + self::content($route, $status);

        return [$status => $success] + self::errors($route) + ['default' => self::PROBLEM];
    }

    /**
     * The body of the success: none for a `204`, nor for a handler whose answer has no known schema.
     *
     * @return array{content?: array<string, mixed>}
     */
    private static function content(Route $route, string $status): array
    {
        $schema = $route->responseSchema ?? ResponseSchema::of($route->handler);

        return $status === '204' ? [] : self::jsonContent($schema);
    }

    /**
     * @param array<string, mixed>|null $schema
     *
     * @return array{content?: array<string, mixed>}
     */
    private static function jsonContent(?array $schema): array
    {
        return $schema === null ? [] : ['content' => ['application/json' => ['schema' => $schema]]];
    }

    /**
     * `400` for a bad page, `404` for a missing path parameter, `422` for invalid fields.
     *
     * @return array<int, array<string, string>> by status
     */
    private static function errors(Route $route): array
    {
        $answers = [
            '400' => Pagination::parameters($route->handler) !== [],
            '404' => $route->pattern->parameters !== [],
            '422' => $route->rules !== [],
        ];

        $answered = array_filter($answers, static fn(bool $answers): bool => $answers);

        return array_map(static fn(): array => self::PROBLEM, $answered);
    }
}
