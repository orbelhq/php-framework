<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use Nyholm\Psr7\Stream;
use Orbel\Config\Config;
use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\PhpFile;
use Orbel\Http\InertBody;
use Orbel\Http\Json;
use Orbel\Http\ProblemDetails;
use Orbel\Http\RequestId;
use Orbel\Http\RequestLog;
use Orbel\Http\UnsafeBodyException;
use Orbel\Log\Logger;
use Orbel\Routing\Router;
use Orbel\Routing\RoutesFiles;
use Orbel\Routing\VersionPolicy;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * The HTTP application. Built once per worker, then handles every request without global state.
 */
final class Application implements RequestHandlerInterface
{
    public const string VERSION = '3.0.0-dev';

    /** The values of `APP_ENV` where `APP_DEBUG` counts: any other one, even misspelled, never debugs. */
    private const array DEBUG_ENVIRONMENTS = ['local', 'development', 'testing'];

    private const string EXAMPLE = 'return static function (Router $router): void { $router->get(...); };';

    /** @var list<class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $middleware = [];

    private ?RequestLog $log = null;

    public readonly Router $router;

    public readonly VersionPolicy $versions;

    /**
     * @param bool $debug true in development with `APP_DEBUG`: errors show their detail, `/docs` is served and
     *                    requests are logged
     */
    public function __construct(public readonly Container $container, public readonly bool $debug = false)
    {
        $this->router = new Router();
        $this->versions = new VersionPolicy();
        $container->instance(self::class, $this);
        $container->instance(Container::class, $container);
        $container->instance(Router::class, $this->router);
        $container->instance(VersionPolicy::class, $this->versions);
    }

    /**
     * Builds an application from a project folder: `.env`, `config/*.php` and the routes files of `routes/`.
     */
    public static function create(string $basePath): self
    {
        $env = Env::load($basePath . '/.env');
        $config = Config::load($basePath . '/config', $env);
        $container = self::container($env, $config);
        $app = new self($container, self::debug($config));
        $app->versions->deprecateFromConfig($config->get('versions.deprecated'));
        $app->loadRoutes($basePath . '/routes');

        return $app;
    }

    private static function container(Env $env, Config $config): Container
    {
        $container = new Container();
        $container->instance(Env::class, $env);
        $container->instance(Config::class, $config);
        Services::register($container, $env);

        return $container;
    }

    /**
     * `APP_DEBUG` counts in the environments of a developer only.
     */
    private static function debug(Config $config): bool
    {
        return $config->bool('app.debug') && in_array($config->string('app.env'), self::DEBUG_ENVIRONMENTS, true);
    }

    /**
     * Loads `routes/api.php`, which lists the domains of each version, such as
     * `return static function (Router $router): void { $router->version(1, Users::routes(...)); };`.
     *
     * A project may also have a file per version: `routes/v{n}.php` and each file of `routes/v{n}/`, such as
     * `routes/v1/users.php`, are loaded under the `/v{n}` prefix. Each one returns such a function too.
     */
    public function loadRoutes(string $directory): void
    {
        foreach (RoutesFiles::in($directory) as $version => $files) {
            $this->loadVersion($version, $files);
        }

        foreach (Files::matching($directory . '/' . RoutesFiles::API) as $file) {
            PhpFile::closure($file, self::EXAMPLE)($this->router);
        }
    }

    /**
     * @param list<string> $files
     */
    private function loadVersion(int $version, array $files): void
    {
        foreach ($files as $file) {
            $this->router->version($version, PhpFile::closure($file, self::EXAMPLE));
        }
    }

    /**
     * @param class-string<MiddlewareInterface>|MiddlewareInterface ...$middleware
     */
    public function middleware(string|MiddlewareInterface ...$middleware): void
    {
        $this->middleware = [...$this->middleware, ...array_values($middleware)];
    }

    /**
     * Writes one line per request to the log.
     */
    public function log(RequestLog $log): void
    {
        $this->log = $log;
    }

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $id = RequestId::from($request);
        $logger = $this->logger();
        $logger->request($id->value);

        try {
            return $this->answer($request->withAttribute(RequestId::class, $id), $id);
        } finally {
            $logger->request(null);
        }
    }

    /**
     * The logger that gives each line the id of its request; a logger of another class reads it in the context.
     */
    private function logger(): Logger
    {
        $logger = $this->dispatcher()->logger();

        return $logger instanceof Logger ? $logger : $this->container->make(Logger::class);
    }

    private function answer(ServerRequestInterface $request, RequestId $id): ResponseInterface
    {
        $start = hrtime(true);
        $response = $this->finish($request, $this->dispatch($request), $id);
        $response = $this->inert($response, $request, $id);

        if ($request->getMethod() === 'HEAD') {
            $response = $response->withBody(Stream::create(''));
        }

        $this->log?->write($request, $response, $id, (hrtime(true) - $start) / 1e6);

        return $response;
    }

    private function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        $errors = new PhpErrors($this->dispatcher()->logger(...));

        return $this->builtIn($request) ?? $errors->during(fn(): ResponseInterface => $this->routed($request));
    }

    /**
     * The answer of Orbel itself: `/health` to any host, for a probe that calls the API by its address, the `421` of
     * a request to a host that is not one of the API, or `/docs` in debug.
     */
    private function builtIn(ServerRequestInterface $request): ?ResponseInterface
    {
        return self::health($request) ?? $this->misdirected($request) ?? $this->docs($request);
    }

    private function misdirected(ServerRequestInterface $request): ?ResponseInterface
    {
        $hosts = $this->container->make(Hosts::class);

        return $this->checksHost($hosts) && !$hosts->own($request->getHeaderLine('Host'))
            ? ProblemDetails::response(421, 'This API does not answer this host.')
            : null;
    }

    /**
     * The host is always checked in debug, where another site could read `/docs` and the errors; out of debug, when
     * `APP_HOSTS` is set.
     */
    private function checksHost(Hosts $hosts): bool
    {
        return $this->debug || $hosts->listed !== [];
    }

    private static function health(ServerRequestInterface $request): ?ResponseInterface
    {
        return $request->getUri()->getPath() === '/health' && in_array($request->getMethod(), ['GET', 'HEAD'], true)
            ? Json::ok(['status' => 'ok'])->withHeader('Cache-Control', 'no-store')
            : null;
    }

    private function docs(ServerRequestInterface $request): ?ResponseInterface
    {
        return $this->debug ? new ApiDocs($this)->handle($request) : null;
    }

    /**
     * The answer of the routes, through the global middleware and the MCP endpoint: a PHP warning or notice there is
     * an error of the request, as `dispatch()` runs it with {@see PhpErrors}.
     */
    private function routed(ServerRequestInterface $request): ResponseInterface
    {
        $dispatcher = $this->dispatcher();

        try {
            $middleware = array_map($dispatcher->resolve(...), $this->middleware);
            $handler = new McpEndpoint($dispatcher, $middleware);

            return new Pipeline($middleware, $handler)->handle($this->versions->resolve($request));
        } catch (Throwable $error) {
            $dispatcher->report($error, $request);

            return ProblemDetails::fromThrowable($error, $this->debug);
        }
    }

    /**
     * The response, or a `500` when a browser could run its body, such as an HTML page of a middleware that loads
     * scripts of another site: the emitter would refuse to send it.
     */
    private function inert(
        ResponseInterface $response,
        ServerRequestInterface $request,
        RequestId $id,
    ): ResponseInterface {
        try {
            new InertBody($response);
        } catch (UnsafeBodyException $error) {
            $this->dispatcher()->report($error, $request);

            return $this->finish($request, ProblemDetails::fromThrowable($error, $this->debug), $id);
        }

        return $response;
    }

    /**
     * The response with its request id, `Deprecation` and `Sunset` for a deprecated version, `Vary: Accept-Version`
     * on a path without a version, and the HTTP semantics.
     */
    private function finish(
        ServerRequestInterface $request,
        ResponseInterface $response,
        RequestId $id,
    ): ResponseInterface {
        $response = $this->versions->announce($request, $response->withHeader(RequestId::HEADER, $id->value));

        if (!$this->versions->isVersioned($request->getUri()->getPath())) {
            $response = $response->withAddedHeader('Vary', 'Accept-Version');
        }

        return HttpSemantics::finish($request, $response);
    }

    private function dispatcher(): RouteDispatcher
    {
        return new RouteDispatcher($this);
    }

    /**
     * Runs a callback with the router, to declare routes outside `routes/` (tests, packages).
     *
     * @param Closure(Router): void $routes
     */
    public function routes(Closure $routes): void
    {
        $routes($this->router);
    }
}
