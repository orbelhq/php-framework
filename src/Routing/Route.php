<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use InvalidArgumentException;
use Orbel\Http\Json;
use Orbel\Validation\DeclaredRules;
use Orbel\Validation\ListRules;
use Psr\Http\Server\MiddlewareInterface;

/**
 * One endpoint and its whole contract: method, path, handler, rules and description. A route file declares it with
 * the fluent methods (`->summary('List users')->rules([...])`); Orbel reads the properties.
 */
final class Route
{
    public private(set) string $summary = '';

    public private(set) string $description = '';

    /** @var array<string, string> field => "required|string|max:80" */
    public private(set) array $rules = [];

    /** The largest JSON body of the route, in bytes. */
    public private(set) int $maxBody = Json::MAX_BODY;

    /** @var list<class-string<MiddlewareInterface>|MiddlewareInterface> */
    public private(set) array $middleware = [];

    /** Whether the route is a tool of the MCP endpoint `/mcp`. */
    public private(set) bool $mcp = false;

    /** @var array<string, mixed>|null the JSON schema of the response body, given by {@see responseSchema()} */
    public private(set) ?array $responseSchema = null;

    public string $method {
        get => $this->endpoint->method;
    }

    public PathPattern $pattern {
        get => $this->endpoint->pattern;
    }

    public string $path {
        get => $this->endpoint->pattern->path;
    }

    /** The API version of the route, such as `1` for the routes of `$router->version(1, ...)`; null for none. */
    public ?int $version {
        get => $this->endpoint->pattern->version;
    }

    /** The MCP tool name: the method and the path, such as `get_v1_products_id` for `GET /v1/products/{id}`. */
    public string $toolName {
        get {
            $path = (string) preg_replace('/:[a-z]+\}/', '}', $this->path);
            $name = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($path)), '_');

            return strtolower($this->method) . '_' . $name;
        }
    }

    /** `Closure`, or the controller method such as `App\Users\UserController@show`. */
    public string $handlerName {
        get => $this->handler instanceof Closure ? 'Closure' : $this->handler[0] . '@' . $this->handler[1];
    }

    /**
     * Whether the OpenAPI document gives the fields of the rules as a body. That of a `DELETE` is read when it is sent,
     * but a server on the way may refuse it (RFC 9110 §9.3.5): the document gives its fields as a query.
     *
     * @internal Orbel reads it for you: it is not part of the public API and may change in a minor release.
     */
    public bool $takesBody {
        get => in_array($this->method, ['POST', 'PUT', 'PATCH'], true);
    }

    /**
     * @param array{class-string, string}|Closure $handler
     */
    public function __construct(public readonly Endpoint $endpoint, public readonly array|Closure $handler) {}

    public function summary(string $summary): self
    {
        $this->summary = $summary;

        return $this;
    }

    public function description(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * @param array<string, string> $rules field => "required|string|max:80"
     *
     * @throws InvalidArgumentException when a rule is unknown, or its arguments are not those it takes
     */
    public function rules(array $rules): self
    {
        $this->rules = $this->takesBody ? DeclaredRules::of($rules) : self::queryRules(DeclaredRules::of($rules));

        return $this;
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<string, string>
     *
     * @throws InvalidArgumentException when one is a field of a list: a query is text, which gives it no type
     */
    private static function queryRules(array $rules): array
    {
        return ListRules::of($rules) === [] ? $rules : throw new InvalidArgumentException(
            'The fields of a list, such as "lines.*.quantity", come in the JSON body of a POST, PUT or PATCH.',
        );
    }

    /**
     * Takes a JSON body of up to this number of bytes, 128 KiB by default: `->maxBody(1_048_576)` for 1 MiB. The
     * files of a form have the limits of PHP, `upload_max_filesize` and `post_max_size`.
     */
    public function maxBody(int $bytes): self
    {
        $this->maxBody = $bytes;

        return $this;
    }

    /**
     * @param class-string<MiddlewareInterface>|MiddlewareInterface ...$middleware
     */
    public function middleware(string|MiddlewareInterface ...$middleware): self
    {
        $this->middleware = [...$this->middleware, ...array_values($middleware)];

        return $this;
    }

    /**
     * Exposes the route as a tool of the MCP endpoint `/mcp`, through the same middleware and validation.
     */
    public function mcp(): self
    {
        $this->mcp = true;

        return $this;
    }

    /**
     * The JSON schema of the response body, for a closure whose return type does not tell it.
     *
     * @param array<string, mixed> $schema
     */
    public function responseSchema(array $schema): self
    {
        $this->responseSchema = $schema;

        return $this;
    }
}
