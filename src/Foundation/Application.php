<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use LogicException;
use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Filesystem\PhpFile;
use Orbel\Http\Deprecation;
use Orbel\Http\Problem;
use Orbel\Routing\Group;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Orbel\Throttle\Throttle;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * An API: its settings, its services and its routes. `bootstrap/app.php` receives it, and sets what the project adds:
 *
 * ```php
 * return static fn(Application $app): Application => $app
 *     ->throttle(requests: 60, seconds: 60);
 * ```
 *
 * Orbel then serves the domains of `src/`. Built once by each worker, the API has no global state.
 *
 * @phpstan-import-type Middleware from Route
 */
final class Application implements RequestHandlerInterface
{
    /** What `bootstrap/app.php` does with the API. */
    private const string BOOTSTRAP = 'return static fn(Application $app): Application => $app->throttle(60, 60);';

    /** The services of the API, given to a constructor or to a controller by their type. */
    private readonly Container $container;

    /**
     * Whether the API is in development: errors show their detail, `/docs` is served and requests are logged.
     *
     * @internal
     */
    public readonly bool $isDebug;

    /** @internal */
    public readonly Wiring $wiring;

    /** @internal */
    public readonly Router $router;

    /** @internal */
    public readonly Problems $problems;

    /**
     * @var list<class-string<MiddlewareInterface>|MiddlewareInterface> those around every route
     *
     * @internal
     */
    public private(set) array $middlewares = [];

    /**
     * @var list<Closure> what the API needs besides its database
     *
     * @internal
     */
    public private(set) array $checks = [];

    /** What answers the requests, built with the first one: `bootstrap/` has then declared everything. */
    private ?Dispatcher $dispatcher = null;

    private readonly Seeds $seeds;

    /**
     * An API without routes yet, for a test; a project is opened with {@see open()}.
     *
     * @param string $folder the folder of the project, where a relative path starts
     */
    public function __construct(public readonly Env $env, string $folder = '')
    {
        $this->isDebug = $env->bool('APP_DEBUG') && $env->isDevelopment();
        $this->container = Services::of($env, $folder);
        $this->wiring = new Wiring($this, $this->container);
        $this->seeds = new Seeds($this->container, $folder);
        $this->router = new Router($this->container);
        $this->problems = new Problems();
    }

    /**
     * The API of a project: the settings of its `.env`, what its `bootstrap/app.php` adds, and the domains of `src/`.
     *
     * @param array<string, string> $settings those that replace the ones of the environment, for a test
     */
    public static function open(string $folder, array $settings = []): self
    {
        $app = new self(Env::load($folder . '/.env', $settings), $folder);

        PhpFile::closure($folder . '/bootstrap/app.php', self::BOOTSTRAP)($app);
        new Domains($folder)->serve($app);

        return $app;
    }

    /**
     * Sets services of the project, or replaces those of Orbel, before anything uses them:
     *
     * ```php
     * $app->services([
     *     OrderRepository::class => SqlOrderRepository::class,
     *     LoggerInterface::class => new JsonLogger(),
     *     SessionStore::class => static fn(Database $database): SessionStore => new DatabaseSessions($database),
     * ]);
     * ```
     *
     * A function runs once, at the first use, with the services that its parameters name by their type.
     *
     * @param array<class-string, class-string|object> $services by the type that asks for them
     *
     * @throws LogicException when a service is in use: what has it would keep it
     */
    public function services(array $services): self
    {
        foreach ($services as $class => $service) {
            $this->container->set($class, $service);
        }

        return $this;
    }

    /**
     * A service of the API, by its type, for a command or a test: `$app->service(UserService::class)`. A class names
     * those that it uses in its constructor instead.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function service(string $class): object
    {
        return $this->container->make($class);
    }

    /**
     * Runs the middlewares around every route, the first one outermost. The call of a tool passes them as a request to
     * `/mcp`: guard some of the routes with a {@see Route::group()}, never by their path here.
     *
     * @param Middleware ...$middlewares
     */
    public function use(string|MiddlewareInterface ...$middlewares): self
    {
        $this->middlewares = [...$this->middlewares, ...array_values($middlewares)];
        $this->dispatcher = null;

        return $this;
    }

    /**
     * Limits each client, by its address, to this number of requests in this number of seconds: `429` beyond.
     */
    public function throttle(int $requests, int $seconds): self
    {
        return $this->use($this->container->make(Throttle::class)->allowing($requests, $seconds));
    }

    /**
     * Opens the versions of the API, from 1 to this one. A domain answers in version 2 with its `UserV2Routes`, or as
     * in version 1 without them. A project that says nothing has version 1 alone.
     *
     * @throws LogicException when the number is not from 1, or they are already open
     */
    public function versions(int $last): self
    {
        array_map($this->router->declare(...), range(1, $last));

        return $this;
    }

    /**
     * Serves routes under the prefix of a version, `/v1`, in an API that has no `src/`, such as the one of a test.
     *
     * @param list<Route|Group> ...$domains
     */
    public function version(int $version, array ...$domains): self
    {
        $this->router->declare($version);
        $this->dispatcher = null;

        foreach ($domains as $routes) {
            $this->router->add($routes, $version);
        }

        return $this;
    }

    /**
     * Serves routes out of every version, such as the webhook of a provider.
     *
     * @param list<Route|Group> $routes
     */
    public function routes(array $routes): self
    {
        $this->router->add($routes);
        $this->dispatcher = null;

        return $this;
    }

    /**
     * Announces the end of a version on each of its responses: `$app->deprecate(1, '2026-12-23', '2027-07-01')`.
     *
     * @param string $since the day that it is deprecated
     * @param string|null $sunset the day that it stops answering
     */
    public function deprecate(int $version, string $since, ?string $sunset = null): self
    {
        $this->router->deprecate($version, new Deprecation($since, $sunset));

        return $this;
    }

    /**
     * Links to the page that explains the end of a deprecated version, on each of its responses.
     */
    public function deprecationLink(int $version, string $url): self
    {
        $deprecation = $this->router->deprecation($version)
            ?? throw new LogicException(sprintf('Deprecate the version %d before its link.', $version));
        $this->router->deprecate($version, $deprecation->explainedBy($url));

        return $this;
    }

    /**
     * Says how the errors of the domains are answered, so that a domain names neither HTTP nor Orbel:
     *
     * ```php
     * $app->problems([
     *     OrderNotFound::class => 404,
     *     OrderClosed::class => new Problem(409, 'https://example.com/problems/order-closed', 'The order is closed'),
     * ]);
     * ```
     *
     * The client reads the message of the error. A class also answers for those that extend it, unless they are listed.
     *
     * @param array<class-string, int|Problem> $problems a status from 400 to 499, or a {@see Problem}
     */
    public function problems(array $problems): self
    {
        $this->problems->add($problems);

        return $this;
    }

    /**
     * The only files of `database/seeds` that `orbel db seed` runs, in this order: `$app->seeds('users')` for
     * `users.php`. Without it, every file of the folder runs, in the order of their names.
     */
    public function seeds(string ...$names): self
    {
        $this->seeds->add(...$names);

        return $this;
    }

    /**
     * Runs the seeds, and tells how many rows each one added. When a row is refused, none is stored.
     *
     * @return array<string, int>
     */
    public function seed(): array
    {
        return $this->seeds->run();
    }

    /**
     * What the API needs besides its database, with the services that each function names by their type:
     * `$app->checks(static fn(PaymentGateway $payments) => $payments->ping());`
     * While one throws, `GET /ready` answers `503`, and a load balancer sends no request to the instance.
     */
    public function checks(Closure ...$checks): self
    {
        $this->checks = [...$this->checks, ...array_values($checks)];
        $this->dispatcher = null;

        return $this;
    }

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return ($this->dispatcher ??= $this->wiring->dispatcher())->handle($request);
    }
}
