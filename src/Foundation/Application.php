<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use InvalidArgumentException;
use Nyholm\Psr7\Stream;
use Orbel\Cache\Cache;
use Orbel\Cache\Counter;
use Orbel\Config\Config;
use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Data\Storage;
use Orbel\Database\Database;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\PhpFile;
use Orbel\Http\InertBody;
use Orbel\Http\Json;
use Orbel\Http\ProblemDetails;
use Orbel\Http\RequestId;
use Orbel\Http\RequestLog;
use Orbel\Http\TrustedProxies;
use Orbel\Http\UnsafeBodyException;
use Orbel\Log\Logger;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Session\Sessions;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use Throwable;

/**
 * The HTTP application. Built once per worker, then handles every request without global state.
 */
final class Application implements RequestHandlerInterface
{
    public const string VERSION = '1.2.0';

    private const string EXAMPLE = 'return static function (Router $router): void { $router->get(...); };';

    /** @var list<class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $middleware = [];

    private ?RequestLog $log = null;

    /**
     * @param bool $debug true outside production with `APP_DEBUG`: errors show their detail, `/docs` is served and
     *                    requests are logged
     */
    public function __construct(
        public readonly Container $container,
        public readonly Router $router,
        public readonly VersionPolicy $versions,
        public readonly bool $debug = false,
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
        self::services($container, $env, $basePath);

        $versions = new VersionPolicy();
        $versions->deprecateFromConfig($config->get('versions.deprecated'));

        $debug = $config->bool('app.debug') && $config->string('app.env', 'production') !== 'production';
        $app = new self($container, new Router(), $versions, $debug);
        $app->loadRoutes($basePath . '/routes');

        return $app;
    }

    /**
     * Registers the services read from `.env`: storage, cache, sessions, database, logger and trusted proxies.
     */
    private static function services(Container $container, Env $env, string $basePath): void
    {
        $storage = $env->path('STORAGE_PATH', $basePath . '/storage');
        $cache = new Cache($storage . '/cache');
        $database = static fn(): Database => $container->make(Database::class);
        $sql = $env->get('STORAGE_DRIVER', 'json') === 'database';
        $container->instance(Storage::class, new Storage($storage, $sql ? $database : null));
        $container->instance(Cache::class, $cache);
        $container->instance(CacheInterface::class, $cache);
        $container->instance(Counter::class, $cache);
        $lifetime = self::lifetime($env);
        $cookies = $env->bool('SESSION_COOKIE');
        $container->set(Sessions::class, static fn(): Sessions => new Sessions(
            $container->make(CacheInterface::class),
            $lifetime,
            $cookies,
        ));
        $container->set(Database::class, static fn(): Database => Database::fromEnv($env));
        $logger = new Logger($env->get('LOG_LEVEL', 'debug'));
        $container->instance(Logger::class, $logger);
        $container->instance(LoggerInterface::class, $logger);
        $container->instance(TrustedProxies::class, new TrustedProxies($env->get('TRUSTED_PROXIES')));
    }

    /**
     * `SESSION_LIFETIME`, checked at startup: a lifetime below one second would keep the sessions forever.
     */
    private static function lifetime(Env $env): int
    {
        $lifetime = $env->int('SESSION_LIFETIME', 7200);

        if ($lifetime < 1) {
            throw new InvalidArgumentException(
                sprintf('SESSION_LIFETIME must be 1 second or more, not %d.', $lifetime),
            );
        }

        return $lifetime;
    }

    /**
     * Loads each `routes/v{n}.php` file under the `/v{n}` prefix. The file returns a function that receives the
     * `Router`, such as `return static function (Router $router): void { $router->get('/users', ...); };`.
     */
    public function loadRoutes(string $directory): void
    {
        foreach (Files::matching(rtrim($directory, '/') . '/v*.php') as $file) {
            $version = (int) substr(basename($file, '.php'), 1);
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
     * Writes one line per request to the log, such as `php://stderr`.
     */
    public function log(RequestLog $log): void
    {
        $this->log = $log;
    }

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $start = hrtime(true);
        $id = RequestId::from($request);
        $response = $this->finish($request, $this->dispatch($request->withAttribute(RequestId::class, $id)), $id);
        $response = $this->inert($response, $request, $id);

        if ($request->getMethod() === 'HEAD') {
            $response = $response->withBody(Stream::create(''));
        }

        $this->log?->write($request, $response, $id, (hrtime(true) - $start) / 1e6);

        return $response;
    }

    private function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->debug && LocalOnly::misdirected($request)) {
            return ProblemDetails::response(421, LocalOnly::DETAIL);
        }

        if ($request->getUri()->getPath() === '/health' && in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return Json::ok(['status' => 'ok'])->withHeader('Cache-Control', 'no-store');
        }

        $docs = $this->debug ? new ApiDocs($this)->handle($request) : null;

        if ($docs !== null) {
            return $docs;
        }

        $dispatcher = $this->dispatcher();

        try {
            $middleware = array_map($dispatcher->resolve(...), $this->middleware);

            $handler = new McpEndpoint($this->router, $dispatcher, $middleware);

            return new Pipeline($middleware, $handler)->handle($this->versions->resolve($request));
        } catch (Throwable $error) {
            $dispatcher->report($error);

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
            $this->dispatcher()->report($error);

            return $this->finish($request, ProblemDetails::fromThrowable($error, $this->debug), $id);
        }

        return $response;
    }

    /**
     * The response with its request id, `Vary: Accept-Version` on a path without a version, and the HTTP semantics.
     */
    private function finish(
        ServerRequestInterface $request,
        ResponseInterface $response,
        RequestId $id,
    ): ResponseInterface {
        $response = $response->withHeader(RequestId::HEADER, $id->value);

        if (!$this->versions->isVersioned($request->getUri()->getPath())) {
            $response = $response->withAddedHeader('Vary', 'Accept-Version');
        }

        return HttpSemantics::finish($request, $response);
    }

    private function dispatcher(): RouteDispatcher
    {
        return new RouteDispatcher($this->container, $this->router, $this->versions, $this->debug);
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
