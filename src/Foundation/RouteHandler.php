<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Response;
use Orbel\Container\Container;
use Orbel\Http\BodyLimit;
use Orbel\Http\HttpException;
use Orbel\Idempotency\Idempotency;
use Orbel\Routing\Endpoint;
use Orbel\Routing\Route;
use Orbel\Routing\RouteMatch;
use Orbel\Routing\Router;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Finds the route of a request, and runs it inside its middlewares. An error is answered here, so that the middlewares
 * of the API also see a `404`, a `405` and a `422`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RouteHandler implements RequestHandlerInterface
{
    private Validators $validators;

    /**
     * @param Container $container builds the middlewares that a route names by their class
     */
    public function __construct(
        private Router $router,
        private Failures $failures,
        private Container $container,
    ) {
        $this->validators = new Validators($router);
    }

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->route($request, $this->router->match($request));
        } catch (Throwable $error) {
            return $this->failures->answer($error, $request);
        }
    }

    /**
     * @throws HttpException 405 when the path has other methods
     */
    private function route(ServerRequestInterface $request, RouteMatch $match): ResponseInterface
    {
        $method = $request->getMethod();
        $endpoint = $match->endpoint($method);

        if ($endpoint !== null) {
            return $this->run($endpoint, $request, $match->parts);
        }

        return self::unanswered($method, $match->headers());
    }

    /**
     * What a path answers to a method of none of its routes: `OPTIONS` asks for the others, in the headers.
     *
     * @param array<string, string> $headers
     *
     * @throws HttpException 405 to any other method
     */
    public static function unanswered(string $method, array $headers): ResponseInterface
    {
        return $method === 'OPTIONS'
            ? new Response(204, $headers)
            : throw new HttpException(405, sprintf('The path does not answer %s.', $method))->withHeaders($headers);
    }

    /**
     * Those of the route, then the keys of its clients: a request is signed in before it gets an answer kept for it.
     *
     * @return list<class-string<MiddlewareInterface>|MiddlewareInterface>
     */
    private static function middlewares(Route $route): array
    {
        return [...$route->middlewares, ...($route->isIdempotent ? [Idempotency::class] : [])];
    }

    private static function kept(
        Route $route,
        ServerRequestInterface $request,
        ResponseInterface $response,
    ): ResponseInterface {
        return $route->maxAge === null ? $response : HttpSemantics::kept($request, $response, $route->maxAge);
    }

    /**
     * Every response of a route of a deprecated version says so, an error too.
     *
     * @param list<string> $parts the parts of the path
     */
    private function run(Endpoint $endpoint, ServerRequestInterface $request, array $parts): ResponseInterface
    {
        $handler = new EndpointHandler($endpoint, $parts, $this->validators);
        $pipeline = Pipeline::of($this->container, self::middlewares($endpoint->route), $handler);

        try {
            // Before the middlewares of the route read the body.
            $request = BodyLimit::on($request, $endpoint->route->maxBody);
            $response = self::kept($endpoint->route, $request, $pipeline->handle($request));
        } catch (Throwable $error) {
            $response = $this->failures->answer($error, $request);
        }

        return $this->router->deprecation($endpoint->version)?->announce($response) ?? $response;
    }
}
