<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use Psr\Http\Server\MiddlewareInterface;

/**
 * One endpoint and its whole contract: method, path, handler, rules and description.
 */
final class Route
{
    private string $summary = '';

    private string $description = '';

    /** @var array<string, string> */
    private array $rules = [];

    /** @var list<class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $middleware = [];

    private ?int $version = null;

    private bool $mcp = false;

    /** @var array<string, mixed>|null */
    private ?array $responseSchema = null;

    /**
     * @param array{class-string, string}|Closure $handler
     */
    public function __construct(
        public readonly string $method,
        public readonly PathPattern $pattern,
        public readonly array|Closure $handler,
    ) {}

    public function summary(string $summary): self
    {
        $this->summary = $summary;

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

    /**
     * @return array<string, mixed>|null
     */
    public function getResponseSchema(): ?array
    {
        return $this->responseSchema;
    }

    public function description(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * @param array<string, string> $rules field => "required|string|max:80"
     */
    public function rules(array $rules): self
    {
        $this->rules = $rules;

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

    public function isMcp(): bool
    {
        return $this->mcp;
    }

    /**
     * The MCP tool name: the method and the path, such as `get_v1_products_id` for `GET /v1/products/{id}`.
     */
    public function getToolName(): string
    {
        $path = (string) preg_replace('/:[a-z]+\}/', '}', $this->getPath());

        $name = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($path)), '_');

        return strtolower($this->method) . '_' . $name;
    }

    public function inVersion(int $version): self
    {
        $this->version = $version;

        return $this;
    }

    public function getPath(): string
    {
        return $this->pattern->path;
    }

    public function getVersion(): ?int
    {
        return $this->version;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * @return array<string, string>
     */
    public function getRules(): array
    {
        return $this->rules;
    }

    /**
     * @return list<class-string<MiddlewareInterface>|MiddlewareInterface>
     */
    public function getMiddleware(): array
    {
        return $this->middleware;
    }

    public function getHandlerName(): string
    {
        if ($this->handler instanceof Closure) {
            return 'Closure';
        }

        return $this->handler[0] . '@' . $this->handler[1];
    }
}
