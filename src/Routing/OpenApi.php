<?php

declare(strict_types=1);

namespace Orbel\Routing;

use stdClass;

/**
 * Builds the OpenAPI 3.1 document of the routes: paths, parameters, bodies from the rules, errors.
 */
final readonly class OpenApi
{
    private const PARAMETERS = [
        'int' => ['type' => 'integer'],
        'string' => ['type' => 'string'],
        'slug' => ['type' => 'string', 'pattern' => '^[a-z0-9]+(?:-[a-z0-9]+)*$'],
        'uuid' => ['type' => 'string', 'format' => 'uuid'],
    ];

    private const TYPES = [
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

    private const PROBLEM = ['$ref' => '#/components/responses/Problem'];

    /** The problem details that every error answers (RFC 9457); `errors` comes with a 422. */
    private const PROBLEM_SCHEMA = [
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
            $path = (string) preg_replace('/\{([a-z_][a-z0-9_]*):[a-z]+\}/', '{$1}', $route->getPath());
            $paths[$path][strtolower($route->method)] = $this->operation($route);
        }

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => $this->title, 'version' => $this->version],
            'paths' => $paths === [] ? new stdClass() : $paths,
            'components' => [
                'schemas' => ['Problem' => self::PROBLEM_SCHEMA],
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
        $schema = self::body($route->getRules());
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
        $texts = ['summary' => $route->getSummary(), 'description' => $route->getDescription()];
        $operation = array_filter($texts, static fn(string $text): bool => $text !== '');
        $operation += $this->versions->isDeprecated($route->getVersion()) ? ['deprecated' => true] : [];
        $rules = $route->getRules();
        $hasBody = $rules !== [] && in_array($route->method, ['POST', 'PUT', 'PATCH'], true);
        $parameters = self::parameters($route, $hasBody ? [] : $rules);

        if ($parameters !== []) {
            $operation['parameters'] = $parameters;
        }

        if ($hasBody) {
            $files = preg_grep('/(^|\|)(file|image)(\||$)/', $rules) !== [];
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
    private static function body(array $rules): array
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
     * Turns the JSON schema of a request body back into validation rules, the reverse of the document.
     *
     * @param array<array-key, mixed> $schema `{"type": "object", "properties": {...}, "required": [...]}`
     *
     * @return array<string, string> field => rules, such as `required|email|max:80`
     */
    public static function rules(array $schema): array
    {
        return SchemaRules::of($schema);
    }

    /**
     * Turns `required|string|max:80` into a JSON schema.
     *
     * @return array{required: bool, schema: array<string, mixed>}
     */
    private static function field(string $rule): array
    {
        $rules = [];

        foreach (explode('|', $rule) as $part) {
            [$name, $arguments] = array_pad(explode(':', $part, 2), 2, '');
            $rules[$name] = $arguments;
        }

        $type = null;

        foreach (self::TYPES as $name => $schemaType) {
            $type ??= array_key_exists($name, $rules) ? $schemaType : null;
        }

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
        $formats = [
            'email' => 'email', 'url' => 'uri', 'date' => 'date', 'datetime' => 'date-time', 'uuid' => 'uuid',
            'file' => 'binary', 'image' => 'binary',
        ];

        foreach ($formats as $rule => $format) {
            if (isset($rules[$rule])) {
                return ['format' => $format];
            }
        }

        return [];
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, int|float|string>
     */
    private static function bounds(?string $type, array $rules): array
    {
        if (isset($rules['file']) || isset($rules['image'])) {
            return isset($rules['max']) ? ['description' => sprintf('At most %s KB', $rules['max'])] : [];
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
     * @return array<int|string, mixed> status codes as keys
     */
    private static function responses(Route $route): array
    {
        $responses = match ($route->method) {
            'POST' => ['201' => ['description' => 'Created']],
            'DELETE' => ['204' => ['description' => 'No content']],
            default => ['200' => ['description' => 'Success, in the data envelope']],
        };
        $schema = ResponseSchema::of($route->handler);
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

        if ($route->getRules() !== []) {
            $responses['422'] = self::PROBLEM;
        }

        return $responses + ['default' => self::PROBLEM];
    }
}
