<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use InvalidArgumentException;
use Orbel\Http\Response;
use Orbel\Session\RequireSession;
use Psr\Http\Server\MiddlewareInterface;

/**
 * A route: a method, a path and a handler, then a short chain for what the types of the handler do not say:
 *
 * ```php
 * Route::get('/users/{id:int}', [UserController::class, 'show'])->summary('Show a user');
 * ```
 *
 * The handler names what it reads by its type: the parameters of the path by their name, `Params`, a `PageRequest`, a
 * `Precondition`, the request, what a middleware put in it under its class, such as the `Session`, or a service of the
 * container. A route is a value: each word of the chain gives another one.
 *
 * @phpstan-type Handler array{class-string, string}|Closure
 * @phpstan-type Middleware MiddlewareInterface|class-string<MiddlewareInterface>
 */
final class Route
{
    public private(set) string $summary = '';

    /** @var class-string<Response<covariant object>>|null what the page or the creation that it answers holds */
    public private(set) ?string $returns = null;

    /** @var list<Middleware> those of its groups first, the first one outermost */
    public private(set) array $middlewares = [];

    /** Whether an AI agent may call the route, as a tool of `POST /mcp`. */
    public private(set) bool $isTool = false;

    /** Whether a request without `If-Match` is refused. */
    public private(set) bool $needsPrecondition = false;

    /** Whether a request that its client sends again gets the first answer. */
    public private(set) bool $isIdempotent = false;

    /** @var array<string, string> what each header of the response says, by name, for the OpenAPI document */
    public private(set) array $headers = [];

    /** The seconds that a client uses the answer without asking again. */
    public private(set) ?int $maxAge = null;

    /** The largest body, in bytes, when it is not that of its type. */
    public private(set) ?int $maxBody = null;

    /**
     * @param Handler $handler
     */
    private function __construct(
        public readonly string $method,
        public private(set) string $path,
        public readonly array|Closure $handler,
    ) {}

    /**
     * @param Handler $handler
     */
    public static function get(string $path, array|Closure $handler): self
    {
        return new self('GET', $path, $handler);
    }

    /**
     * @param Handler $handler
     */
    public static function post(string $path, array|Closure $handler): self
    {
        return new self('POST', $path, $handler);
    }

    /**
     * @param Handler $handler
     */
    public static function put(string $path, array|Closure $handler): self
    {
        return new self('PUT', $path, $handler);
    }

    /**
     * @param Handler $handler
     */
    public static function patch(string $path, array|Closure $handler): self
    {
        return new self('PATCH', $path, $handler);
    }

    /**
     * @param Handler $handler
     */
    public static function delete(string $path, array|Closure $handler): self
    {
        return new self('DELETE', $path, $handler);
    }

    /**
     * Routes under one prefix, with guards written once: `Route::group('/admin')->requireSession()->routes([...])`.
     */
    public static function group(string $prefix): Group
    {
        return new Group($prefix);
    }

    /**
     * The name of the operation in the OpenAPI document.
     */
    public function summary(string $summary): self
    {
        $route = clone $this;
        $route->summary = $summary;

        return $route;
    }

    /**
     * The response that a `Page`, a `Created` or an `Accepted` holds, which its type cannot say:
     * `->returns(UserResponse::class)`.
     *
     * @param class-string<Response<covariant object>> $response
     */
    public function returns(string $response): self
    {
        $route = clone $this;
        $route->returns = $response;

        return $route;
    }

    /**
     * Runs the middlewares around the route, inside those it already has.
     *
     * @param Middleware ...$middlewares
     */
    public function use(string|MiddlewareInterface ...$middlewares): self
    {
        $route = clone $this;
        $route->middlewares = [...$this->middlewares, ...array_values($middlewares)];

        return $route;
    }

    /**
     * Answers `401` without a valid session, which the handler gets by its type, `Session`.
     */
    public function requireSession(): self
    {
        return $this->use(RequireSession::class);
    }

    /**
     * Answers `428` to a request without `If-Match` (RFC 6585 §3), so that no client writes over a version that it has
     * not read. The handler takes a `Precondition`, which checks it.
     */
    public function requirePrecondition(): self
    {
        $route = clone $this;
        $route->needsPrecondition = true;

        return $route;
    }

    /**
     * Runs a `POST` or a `PATCH` once, however many times its client sends it with the same `Idempotency-Key`: the
     * others get the answer of the first. `400` without a key, `409` while the first one runs, `422` when the key came
     * with another request. The handler runs in a transaction, which also keeps its answer, for `IDEMPOTENCY_LIFETIME`
     * seconds: do not answer a secret, and call no slow service. `orbel make migration idempotency` writes its table.
     *
     * A key belongs to the account of `requireSession()`, or to the `Authorization` that the client sends. A middleware
     * that signs clients in by another header or by a cookie must name them with an {@see \Orbel\Http\Actor}.
     *
     * @experimental it follows a draft of the IETF, and may change in a minor release
     */
    public function idempotent(): self
    {
        $route = clone $this;
        $route->isIdempotent = true;

        return $route;
    }

    /**
     * Lets a client, and the caches between, use the answer of a `GET` for these seconds without asking again:
     * `->cache(3600)`. The answer to a request with `Authorization` or the session cookie stays private. Without it, a
     * client asks each time, and gets a `304` when nothing changed.
     *
     * @throws InvalidArgumentException when it is no `GET`, or the time is below one second
     */
    public function cache(int $seconds): self
    {
        if ($this->method !== 'GET' || $seconds < 1) {
            throw new InvalidArgumentException('cache() keeps the answer of a GET, for 1 second or more.');
        }

        $route = clone $this;
        $route->maxAge = $seconds;

        return $route;
    }

    /**
     * Describes a header of the response in the OpenAPI document. Those of Orbel, such as `ETag`, are there already.
     */
    public function header(string $name, string $description): self
    {
        $route = clone $this;
        $route->headers[$name] = $description;

        return $route;
    }

    /**
     * Lets an AI agent call the route, as a tool of `POST /mcp`: expose only what an agent should be able to do.
     */
    public function mcp(): self
    {
        $route = clone $this;
        $route->isTool = true;

        return $route;
    }

    /**
     * Takes a body of up to this number of bytes. A larger one answers `413` before the middlewares of the route, also
     * when the handler reads the request itself: without this limit, only the server bounds that body. By default a
     * JSON body has 128 KiB, and a form the limits of PHP, `upload_max_filesize` and `post_max_size`, which PHP applies
     * first, whatever the route says.
     */
    public function maxBody(int $bytes): self
    {
        $route = clone $this;
        $route->maxBody = $bytes;

        return $route;
    }

    /**
     * The route in a group or a version.
     *
     * @internal
     *
     * @param list<Middleware> $middlewares
     */
    public function within(string $prefix, array $middlewares = []): self
    {
        $route = clone $this;
        $route->path = rtrim($prefix . $this->path, '/');
        $route->middlewares = [...$middlewares, ...$this->middlewares];

        return $route;
    }

    /**
     * The name of the operation in the OpenAPI document and for an AI agent: `get_v1_users_id`.
     */
    public function operation(): string
    {
        $path = (string) preg_replace('/:[a-z]+\}/', '}', $this->path);

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($this->method . $path)), '_');
    }

    /**
     * `App\Users\UserController::show`, or `Closure`.
     */
    public function handlerName(): string
    {
        return $this->handler instanceof Closure ? 'Closure' : implode('::', $this->handler);
    }
}
