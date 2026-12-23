<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Data\PageRequest;
use Orbel\Session\RequireSession;
use Orbel\Validation\Field;
use Psr\Http\Server\MiddlewareInterface;
use stdClass;

/**
 * The OpenAPI 3.1 document of the routes, read from their paths, the types of their handlers and their guards.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class OpenApi
{
    private const array PROBLEM = ['$ref' => '#/components/responses/Problem'];

    private const array PAGE = [
        'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => PageRequest::MAX_NUMBER, 'default' => 1],
        'per_page' => [
            'type' => 'integer',
            'minimum' => 1,
            'maximum' => PageRequest::MAX_SIZE,
            'default' => PageRequest::DEFAULT_SIZE,
        ],
    ];

    private const array COMPONENTS = [
        'securitySchemes' => ['Session' => [
            'type' => 'http',
            'scheme' => 'bearer',
            'description' => 'The token of a session. With SESSION_COOKIE=true the session cookie works too, and a '
                . 'request that changes something then sends X-CSRF-Token.',
        ]],
        'schemas' => [
            'Problem' => [
                'type' => 'object',
                'required' => ['type', 'title', 'status'],
                'properties' => [
                    'type' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'status' => ['type' => 'integer'],
                    'detail' => ['type' => 'string'],
                    'instance' => ['type' => 'string', 'format' => 'uri-reference'],
                    'errors' => [
                        'type' => 'object',
                        'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                ],
            ],
            'PageMeta' => [
                'type' => 'object',
                'required' => ['page', 'per_page', 'total', 'last_page'],
                'properties' => [
                    'page' => ['type' => 'integer'],
                    'per_page' => ['type' => 'integer'],
                    'total' => ['type' => 'integer'],
                    'last_page' => ['type' => 'integer'],
                ],
            ],
        ],
        'responses' => ['Problem' => [
            'description' => 'An error, as problem details (RFC 9457)',
            'content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Problem']]],
        ]],
    ];

    public function __construct(private Router $router) {}

    /**
     * @param array{title: string, version: string} $info
     *
     * @return array<string, mixed>
     */
    public function document(array $info): array
    {
        $paths = [];

        foreach ($this->router->endpoints as $endpoint) {
            $path = (string) preg_replace('/:[a-z]+\}/', '}', $endpoint->route->path);
            $paths[$path][strtolower($endpoint->route->method)] = $this->operation($endpoint);
        }

        return [
            'openapi' => '3.1.0',
            'info' => $info,
            'paths' => $paths === [] ? new stdClass() : $paths,
            'components' => self::COMPONENTS,
        ];
    }

    /**
     * The JSON schema of everything that a route reads, for an AI agent: its path, its fields and its page.
     *
     * @return array{type: string, properties: stdClass|array<string, mixed>, required: list<string>}
     */
    public static function inputSchema(Endpoint $endpoint): array
    {
        $path = self::pathSchemas($endpoint);
        $fields = $endpoint->action->params->fields ?? [];
        $names = array_map(static fn(Field $field): string => $field->name, $fields);
        $schemas = array_map(static fn(Field $field): array => $field->schema(), $fields);
        $required = array_filter($fields, static fn(Field $field): bool => $field->isRequired);
        $properties = $path + array_combine($names, $schemas) + ($endpoint->action->isPaginated ? self::PAGE : []);

        return [
            'type' => 'object',
            'properties' => $properties === [] ? new stdClass() : $properties,
            'required' => [...array_keys($path), ...array_column($required, 'name')],
        ];
    }

    /**
     * Whether the route answers only with a session: a guard of the whole API is not read, as it would guard the
     * sign-in too.
     */
    public static function needsSession(Route $route): bool
    {
        return array_any(
            $route->middlewares,
            static fn(string|MiddlewareInterface $middleware): bool => is_a($middleware, RequireSession::class, true),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(Endpoint $endpoint): array
    {
        $route = $endpoint->route;
        $isDeprecated = $this->router->deprecation($endpoint->version) !== null;

        return array_filter([
            'operationId' => $route->operation(),
            'summary' => $route->summary,
            'deprecated' => $isDeprecated,
            'parameters' => [...self::parameters($endpoint), ...HeaderSchemas::sent($endpoint)],
            'requestBody' => self::body($endpoint),
            'security' => self::needsSession($route) ? [['Session' => []]] : [],
        ], static fn(mixed $value): bool => !in_array($value, ['', false, []], true))
            + ['responses' => self::success($endpoint) + self::problems($endpoint)];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function pathSchemas(Endpoint $endpoint): array
    {
        $parameters = array_filter(
            $endpoint->action->segments,
            static fn(Segment $segment): bool => $segment->isParameter(),
        );

        return array_combine(
            array_column($parameters, 'text'),
            array_map(static fn(Segment $segment): array => $segment->schema(), $parameters),
        );
    }

    /**
     * The values that a route takes in its path and in its query, with the page of a list.
     *
     * @return list<array<string, mixed>>
     */
    private static function parameters(Endpoint $endpoint): array
    {
        $path = self::pathSchemas($endpoint);
        $schema = self::inputSchema($endpoint);
        $query = ($endpoint->action->readsQuery() ? (array) $schema['properties'] : [])
            + ($endpoint->action->isPaginated ? self::PAGE : []);

        return array_map(static fn(string $name): array => [
            'name' => $name,
            'in' => isset($path[$name]) ? 'path' : 'query',
            'required' => in_array($name, $schema['required'], true),
            'schema' => ($path + $query)[$name],
        ], array_keys($path + $query));
    }

    /**
     * The body of a route, a form when it holds a file.
     *
     * @return array<string, mixed>
     */
    private static function body(Endpoint $endpoint): array
    {
        $params = $endpoint->action->params;

        if ($params === null || $endpoint->action->readsQuery()) {
            return [];
        }

        $type = $params->takesFiles() ? 'multipart/form-data' : 'application/json';

        return ['required' => true, 'content' => [$type => ['schema' => $params->schema()]]];
    }

    /**
     * @return array<int, array<string, mixed>> by status
     */
    private static function success(Endpoint $endpoint): array
    {
        $schema = ResponseSchema::of($endpoint->action);
        $content = $schema === null ? [] : ['content' => ['application/json' => ['schema' => $schema]]];

        $headers = HeaderSchemas::answered($endpoint);

        return [ResponseSchema::status($endpoint->action) => ['description' => 'Success']
            + ($headers === [] ? [] : ['headers' => $headers]) + $content];
    }

    /**
     * The problems that the route itself makes possible; `default` stands for any other one.
     *
     * @return array<int|string, array<string, string>> by status
     */
    private static function problems(Endpoint $endpoint): array
    {
        $action = $endpoint->action;
        $isIdempotent = $endpoint->route->isIdempotent;
        $possible = array_filter([
            400 => $isIdempotent || $action->isPaginated || ($action->params !== null && !$action->readsQuery()),
            401 => self::needsSession($endpoint->route),
            404 => self::pathSchemas($endpoint) !== [],
            409 => $isIdempotent,
            412 => $action->takesPrecondition,
            422 => $isIdempotent || $action->params !== null,
            428 => $endpoint->route->needsPrecondition,
            'default' => true,
        ]);

        return array_map(static fn(): array => self::PROBLEM, $possible);
    }
}
