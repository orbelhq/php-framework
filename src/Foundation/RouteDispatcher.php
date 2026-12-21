<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Container\Container;
use Orbel\Data\Storage;
use Orbel\Data\Table;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Orbel\Http\ProblemDetails;
use Orbel\Routing\RouteMatch;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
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
    public function __construct(
        private Container $container,
        private Router $router,
        private VersionPolicy $versions,
        private bool $debug,
    ) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->dispatch($request);
        } catch (Throwable $error) {
            $this->report($error);

            return ProblemDetails::fromThrowable($error, $this->debug);
        }
    }

    /**
     * Logs an unexpected error, the cause of a `500`, with the file and line it comes from.
     */
    public function report(Throwable $error): void
    {
        $logger = $this->container->has(LoggerInterface::class) ? $this->container->get(LoggerInterface::class) : null;

        if ($error instanceof HttpException || !$logger instanceof LoggerInterface) {
            return;
        }

        $at = $error->getFile() . ':' . $error->getLine();
        $logger->error($error::class . ': ' . $error->getMessage(), ['at' => $at]);
    }

    private function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        $allowed = $request->getMethod() === 'OPTIONS' ? $this->router->allowed($request->getUri()->getPath()) : [];

        if ($allowed !== []) {
            return Json::noContent()->withHeader('Allow', implode(', ', $allowed));
        }

        $match = $this->router->match($request->getMethod(), $request->getUri()->getPath());
        $request = $request->withAttribute(RouteMatch::class, $match);

        $middleware = array_map($this->resolve(...), $match->route->getMiddleware());
        $tables = fn(string $name): Table => $this->container->make(Storage::class)->table($name);
        $invoker = new ControllerInvoker($this->container, new Validator($tables));
        $pipeline = new Pipeline([...$middleware, new IfMatch($this)], new RouteHandler($invoker));

        return $this->versions->decorate($pipeline->handle($request), $match->route->getVersion());
    }

    /**
     * @param class-string<MiddlewareInterface>|MiddlewareInterface $middleware
     */
    public function resolve(string|MiddlewareInterface $middleware): MiddlewareInterface
    {
        return $middleware instanceof MiddlewareInterface ? $middleware : $this->container->make($middleware);
    }
}
