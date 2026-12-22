<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use Orbel\Cache\Locks;
use Orbel\Data\Storage;
use Orbel\Data\Table;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Orbel\Http\ProblemDetails;
use Orbel\Http\RequestId;
use Orbel\Log\ThrowableContext;
use Orbel\Routing\RouteMatch;
use Orbel\Routing\Router;
use Orbel\Validation\Validator;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Matches the route and runs its middleware and controller. Every error becomes a problem details
 * response here, so that global middleware also see `404`, `405` and `422` responses.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RouteDispatcher implements RequestHandlerInterface
{
    public function __construct(private Application $app) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->dispatch($request);
        } catch (Throwable $error) {
            $this->report($error, $request);

            return ProblemDetails::fromThrowable($error, $this->app->debug);
        }
    }

    public function router(): Router
    {
        return $this->app->router;
    }

    public function hosts(): Hosts
    {
        return $this->app->container->make(Hosts::class);
    }

    /**
     * Logs the error of a `500` or more, with where it comes from and its request. Its message is a value of
     * the line, never the text whose placeholders are replaced: it can hold what a client sent.
     */
    public function report(Throwable $error, ServerRequestInterface $request): void
    {
        if (self::isAnswer($error)) {
            return;
        }

        $id = $request->getAttribute(RequestId::class);
        $this->logger()?->error('Request failed: {error}', [
            'error' => ThrowableContext::summary($error),
            'exception' => $error,
            'method' => $request->getMethod(),
            'path' => $request->getUri()->getPath(),
        ] + ($id instanceof RequestId ? ['request_id' => $id->value] : []));
    }

    /**
     * Whether the error only tells the client what is wrong with the request: a `404`, a `422`...
     */
    private static function isAnswer(Throwable $error): bool
    {
        return $error instanceof HttpException && $error->status < 500;
    }

    /**
     * @param class-string<MiddlewareInterface>|MiddlewareInterface $middleware
     */
    public function resolve(string|MiddlewareInterface $middleware): MiddlewareInterface
    {
        return $middleware instanceof MiddlewareInterface ? $middleware : $this->app->container->make($middleware);
    }

    public function logger(): ?LoggerInterface
    {
        $container = $this->app->container;
        $logger = $container->has(LoggerInterface::class) ? $container->get(LoggerInterface::class) : null;

        return $logger instanceof LoggerInterface ? $logger : null;
    }

    private function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        return $this->preflight($request) ?? $this->routed($request);
    }

    /**
     * The `204` of an `OPTIONS` request with the methods its path allows, or null.
     */
    private function preflight(ServerRequestInterface $request): ?ResponseInterface
    {
        $path = $request->getUri()->getPath();
        $allowed = $request->getMethod() === 'OPTIONS' ? $this->app->router->allowed($path) : [];

        return $allowed === [] ? null : Json::noContent()->withHeader('Allow', implode(', ', $allowed));
    }

    /**
     * The answer of the matched route, through its middleware, `If-Match` and its controller.
     */
    private function routed(ServerRequestInterface $request): ResponseInterface
    {
        $match = $this->app->router->match($request->getMethod(), $request->getUri()->getPath());
        $middleware = array_map($this->resolve(...), $match->route->middleware);
        $ifMatch = new IfMatch($this, fn(Closure $work): ResponseInterface => $this->exclusive($match, $work));
        $pipeline = new Pipeline([...$middleware, $ifMatch], new RouteHandler($this->invoker()));
        $response = $pipeline->handle($request->withAttribute(RouteMatch::class, $match));

        return $this->app->versions->decorate($response, $match->route->version);
    }

    /**
     * Runs the work under the lock of the resource of the route, or with no lock in an application without a
     * storage folder.
     *
     * @param Closure(): ResponseInterface $work
     */
    private function exclusive(RouteMatch $match, Closure $work): ResponseInterface
    {
        $container = $this->app->container;

        return $container->bound(Locks::class)
            ? $container->make(Locks::class)->hold(self::lockName($match), $work)
            : $work();
    }

    /**
     * One name for every path that reaches the same resource, such as `/v1/notes/01/` and `/v2/notes/1`: the route
     * with its version and its parameters erased, then the typed values of the request.
     */
    private static function lockName(RouteMatch $match): string
    {
        $route = (string) preg_replace(['#^/v[0-9]+(?=/)#', '/\{[^}]*\}/'], ['', '{}'], $match->route->path);

        return hash('xxh128', implode("\0", [$route, ...$match->parameters]));
    }

    private function invoker(): ControllerInvoker
    {
        $tables = fn(string $name): Table => $this->app->container->make(Storage::class)->table($name);

        return new ControllerInvoker($this->app->container, new Validator($tables));
    }
}
