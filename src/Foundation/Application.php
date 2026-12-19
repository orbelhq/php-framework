<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use Orbel\Cache\Cache;
use Orbel\Config\Config;
use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Data\Storage;
use Orbel\Database\Database;
use Orbel\Http\ProblemDetails;
use Orbel\Routing\RouteMatch;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\SimpleCache\CacheInterface;
use Throwable;

/**
 * The HTTP application. Built once per worker, then handles every request without global state.
 */
final class Application implements RequestHandlerInterface
{
    public const VERSION = '0.2.1';

    /** @var list<class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $middleware = [];

    public function __construct(
        private readonly Container $container,
        private readonly Router $router,
        private readonly VersionPolicy $versions,
        private readonly bool $debug = false,
    ) {
        $container->instance(self::class, $this);
        $container->instance(Container::class, $container);
        $container->instance(Router::class, $router);
        $container->instance(VersionPolicy::class, $versions);
    }

    /**
     * Builds an application from a project folder: `.env`, `config/*.php` and `routes/v*.php`.
     */
    public static function create(string $basePath): self
    {
        $env = Env::load($basePath . '/.env');
        $config = Config::load($basePath . '/config', $env);

        $container = new Container();
        $container->instance(Env::class, $env);
        $container->instance(Config::class, $config);
        $storage = $env->get('ORBEL_STORAGE_PATH', $basePath . '/storage');
        $cache = new Cache($storage . '/cache');
        $container->instance(Storage::class, new Storage($storage));
        $container->instance(Cache::class, $cache);
        $container->instance(CacheInterface::class, $cache);
        $container->set(Database::class, static fn(): Database => Database::fromEnv($env));

        $app = new self($container, new Router(), new VersionPolicy(), $config->bool('app.debug'));
        $app->loadRoutes($basePath . '/routes');

        return $app;
    }

    /**
     * Loads each `routes/v{n}.php` file under the `/v{n}` prefix. The file receives `$router`.
     */
    public function loadRoutes(string $directory): void
    {
        $files = glob(rtrim($directory, '/') . '/v*.php');

        foreach ($files === false ? [] : $files as $file) {
            $version = (int) substr(basename($file, '.php'), 1);
            $this->router->version($version, static function (Router $router) use ($file): void {
                require $file;
            });
        }
    }

    /**
     * @param class-string<MiddlewareInterface>|MiddlewareInterface ...$middleware
     */
    public function middleware(string|MiddlewareInterface ...$middleware): void
    {
        $this->middleware = [...$this->middleware, ...array_values($middleware)];
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function versions(): VersionPolicy
    {
        return $this->versions;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->dispatch($request);
        } catch (Throwable $error) {
            return ProblemDetails::fromThrowable($error, $this->debug);
        }
    }

    private function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        $request = $this->versions->resolve($request);
        $match = $this->router->match($request->getMethod(), $request->getUri()->getPath());
        $request = $request->withAttribute(RouteMatch::class, $match);

        $middleware = array_map($this->resolveMiddleware(...), [...$this->middleware, ...$match->route->getMiddleware()]);
        $invoker = new ControllerInvoker($this->container, new Validator());
        $pipeline = new Pipeline($middleware, new RouteHandler($invoker));

        return $this->versions->decorate($pipeline->handle($request), $match->route->version());
    }

    /**
     * @param class-string<MiddlewareInterface>|MiddlewareInterface $middleware
     */
    private function resolveMiddleware(string|MiddlewareInterface $middleware): MiddlewareInterface
    {
        return $middleware instanceof MiddlewareInterface ? $middleware : $this->container->make($middleware);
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
