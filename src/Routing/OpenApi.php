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

    private const array TYPES = [
        'string' => 'string',
        'email' => 'string',
        'url' => 'string',
        'date' => 'string',
        'datetime' => 'string',
        'uuid' => 'string',
        'integer' => 'integer',
        'numeric' => 'number',
        'boolean' => 'boolean',
        'array' => 'array',
        'file' => 'string',
        'image' => 'string',
        'in' => 'string',
    ];

    /** rule => JSON schema format */
    private const array FORMATS = [
        'email' => 'email',
        'url' => 'uri',
        'date' => 'date',
        'datetime' => 'date-time',
        'uuid' => 'uuid',
        'file' => 'binary',
        'image' => 'binary',
    ];

    private const array PROBLEM = ['$ref' => '#/components/responses/Problem'];

    public function __construct(
        private string $title,
        private string $version,
        private VersionPolicy $versions = new VersionPolicy(),
    ) {}

    /**
     * @param list<Route> $routes
     *
     * @return array<string, mixed>
     */
    public function document(array $routes): array
    {
        $paths = [];

        foreach ($routes as $route) {
            $path = (string) preg_replace('/\{([a-z_][a-z0-9_]*):[a-z]+\}/', '{$1}', $route->path);
            $paths[$path][strtolower($route->method)] = $this->operation($route);
        }

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => $this->title, 'version' => $this->version],
            'paths' => $paths === [] ? new stdClass() : $paths,
            'components' => [
                'schemas' => ['Problem' => ResponseSchema::PROBLEM],
                'responses' => ['Problem' => [
                    'description' => 'An error, as problem details (RFC 9457)',
                    'content' => ['application/problem+json' => [
                        'schema' => ['$ref' => '#/components/schemas/Problem'],
                    ]],
                ]],
            ],
        ];
    }

    /**
     * The JSON schema of everything a route reads: its path parameters and the fields of its rules.
     *
     * @return array<string, mixed>
     */
    public static function inputSchema(Route $route): array
    {
        $schema = self::body($route->rules);
        $parameters = array_map(static fn(string $type): array => self::PARAMETERS[$type], $route->pattern->parameters);
        $properties = $parameters + (array) $schema['properties'] + Pagination::parameters($route->handler);
        $required = [...array_keys($parameters), ...(array) ($schema['required'] ?? [])];

        return ['type' => 'object', 'properties' => $properties === [] ? new stdClass() : $properties]
            + ($required === [] ? [] : ['required' => $required]);
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(Route $route): array
    {
        $texts = ['summary' => $route->summary, 'description' => $route->description];
        $operation = array_filter($texts, static fn(string $text): bool => $text !== '');
        $operation += $this->versions->isDeprecated($route->version) ? ['deprecated' => true] : [];
        $rules = $route->rules;
        $hasBody = $rules !== [] && in_array($route->method, ['POST', 'PUT', 'PATCH'], true);
        $parameters = self::parameters($route, $hasBody ? [] : $rules);

        if ($parameters !== []) {
            $operation['parameters'] = $parameters;
        }

        if ($hasBody) {
            $files = Rule::takeFiles($rules);
            $content = [$files ? 'multipart/form-data' : 'application/json' => ['schema' => self::body($rules)]];
            $operation['requestBody'] = ['required' => true, 'content' => $content];
        }

        return $operation + ['responses' => self::responses($route)];
    }

    /**
     * The path parameters, the query fields of the rules, then `page` and `per_page` on a paginated list.
     *
     * @param array<string, string> $query
     *
     * @return list<array<string, mixed>>
     */
    private static function parameters(Route $route, array $query): array
    {
        $parameters = [];

        foreach ($route->pattern->parameters as $name => $type) {
            $parameters[] = ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => self::PARAMETERS[$type]];
        }

        foreach ($query as $name => $rule) {
            $parameters[] = ['name' => $name, 'in' => 'query', ...self::field($rule)];
        }

        foreach (Pagination::parameters($route->handler) as $name => $schema) {
            $parameters[] = ['name' => $name, 'in' => 'query', 'required' => false, 'schema' => $schema];
        }

        return $parameters;
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, mixed>
     */
    public static function body(array $rules): array
    {
        $properties = [];
        $required = [];

        foreach ($rules as $name => $rule) {
            $field = self::field($rule);
            $properties[$name] = $field['schema'];

            if ($field['required']) {
                $required[] = $name;
            }
        }

        return ['type' => 'object', 'properties' => $properties] + ($required === [] ? [] : ['required' => $required]);
    }

    /**
     * Turns `required|string|max:80` into a JSON schema.
     *
     * @return array{required: bool, schema: array<string, mixed>}
     */
    private static function field(string $rule): array
    {
        $rules = [];

        foreach (Rule::parse($rule) as $part) {
            $rules[$part->name] = implode(',', $part->arguments);
        }

        $name = array_find_key(self::TYPES, static fn(string $type, string $name): bool => isset($rules[$name]));
        $type = $name === null ? null : self::TYPES[$name];

        $schema = $type === null ? [] : ['type' => isset($rules['nullable']) ? [$type, 'null'] : $type];
        $schema += self::format($rules);
        $schema += isset($rules['in']) ? ['enum' => explode(',', $rules['in'])] : [];

        return ['required' => isset($rules['required']), 'schema' => $schema + self::bounds($type, $rules)];
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array{format?: string}
     */
    private static function format(array $rules): array
    {
        $rule = array_find_key(self::FORMATS, static fn(string $format, string $rule): bool => isset($rules[$rule]));

        return $rule === null ? [] : ['format' => self::FORMATS[$rule]];
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, int|float|string>
     */
    private static function bounds(?string $type, array $rules): array
    {
        if (isset($rules['file']) || isset($rules['image'])) {
            return self::fileBounds($rules);
        }

        $keys = match ($type) {
            'string' => ['minLength', 'maxLength'],
            'array' => ['minItems', 'maxItems'],
            'integer', 'number' => ['minimum', 'maximum'],
            default => null,
        };
        $bounds = [];

        foreach ($keys === null ? [] : ['min' => $keys[0], 'max' => $keys[1]] as $rule => $key) {
            if (isset($rules[$rule]) && is_numeric($rules[$rule])) {
                $bounds[$key] = $rules[$rule] + 0;
            }
        }

        return $bounds;
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, string>
     */
    private static function fileBounds(array $rules): array
    {
        return isset($rules['max']) ? ['description' => sprintf('At most %s KB', $rules['max'])] : [];
    }

    /**
     * @return array<int|string, mixed> status codes as keys
     */
    private static function responses(Route $route): array
    {
        $responses = match ($route->method) {
            'POST' => ['201' => ['description' => 'Created']],
            'DELETE' => ['204' => ['description' => 'No content']],
            default => ['200' => ['description' => 'Success, in the data envelope']],
        };
        $schema = $route->responseSchema ?? ResponseSchema::of($route->handler);
        $status = (string) array_key_first($responses);

        if ($schema !== null && $status !== '204') {
            $responses[$status]['content'] = ['application/json' => ['schema' => $schema]];
        }

        if (Pagination::parameters($route->handler) !== []) {
            $responses['400'] = self::PROBLEM;
        }

        if ($route->pattern->parameters !== []) {
            $responses['404'] = self::PROBLEM;
        }

        if ($route->rules !== []) {
            $responses['422'] = self::PROBLEM;
        }

        return $responses + ['default' => self::PROBLEM];
    }
}
