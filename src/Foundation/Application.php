<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use LogicException;
use Orbel\Config\Env;
use Orbel\Container\Container;
use Orbel\Data\Seeder;
use Orbel\Database\Database;
use Orbel\Database\Migrator;
use Orbel\Filesystem\PhpFile;
use Orbel\Http\Deprecation;
use Orbel\Http\Problem;
use Orbel\Idempotency\Keys;
use Orbel\Routing\Endpoint;
use Orbel\Routing\Group;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Orbel\Throttle\Throttle;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionFunction;
use ReflectionParameter;

/**
 * An API: its settings, its services and its routes. `bootstrap/app.php` receives it first, and sets what every domain
 * shares, then `bootstrap/routes.php`, which declares what it serves:
 *
 * ```php
 * return static fn(Application $app): Application => $app
 *     ->version(1, UserRoutes::all(), OrderRoutes::all())
 *     ->seeds('users', 'orders');
 * ```
 *
 * Built once by each worker, it answers every request without a global state.
 *
 * @phpstan-import-type Middleware from Route
 */
final class Application implements RequestHandlerInterface
{
    /** What the files of `bootstrap/` do with the API, in order: its settings, then its domains. */
    private const array BOOTSTRAP = [
        'bootstrap/app.php' => 'return static fn(Application $app): Application => $app->throttle(60, 60);',
        'bootstrap/routes.php' => 'return static fn(Application $app): Application => $app->version(1, ...);',
    ];

    private const string SEED = 'return static function (Seeder $seeder, UserService $users): void { ... };';

    /** The values of `APP_ENV` where `APP_DEBUG` counts: any other one, even misspelled, never debugs. */
    private const array DEBUG_ENVIRONMENTS = ['local', 'development', 'testing'];

    /** The services of the API, given to a constructor or to a controller by their type. */
    public readonly Container $container;

    /**
     * Whether the API is in development: errors show their detail, `/docs` is served and requests are logged.
     *
     * @internal
     */
    public readonly bool $isDebug;

    /** @internal */
    public readonly Router $router;

    /** @internal */
    public readonly Problems $problems;

    private readonly Dispatcher $dispatcher;

    /** @var list<string> the seeds, by the name of their file */
    private array $seeds = [];

    /**
     * An API without routes yet, for a test; a project is opened with {@see open()}.
     *
     * @param string $folder the folder of the project, where a relative path starts
     */
    public function __construct(public readonly Env $env, private readonly string $folder = '')
    {
        $this->isDebug = $env->bool('APP_DEBUG')
            && in_array($env->get('APP_ENV', 'production'), self::DEBUG_ENVIRONMENTS, true);
        $this->container = Services::of($env, $folder);
        $this->container->instance(self::class, $this);
        $this->router = new Router($this->container);
        $this->problems = new Problems();
        $this->dispatcher = new Dispatcher($this);
    }

    /**
     * The API of a project: the settings of its `.env`, and what its `bootstrap/` declares.
     *
     * @param array<string, string> $settings those that replace the ones of the environment, for a test
     */
    public static function open(string $folder, array $settings = []): self
    {
        $app = new self(Env::load($folder . '/.env', $settings), $folder);

        foreach (self::BOOTSTRAP as $file => $example) {
            PhpFile::closure($folder . '/' . $file, $example)($app);
        }

        return $app;
    }

    /**
     * How the OpenAPI document and the server of the tools name the API.
     *
     * @return array{name: string, version: string}
     *
     * @internal
     */
    public function identity(): array
    {
        return [
            'name' => $this->env->get('APP_NAME', 'Orbel API'),
            'version' => $this->env->get('APP_VERSION', '1.0.0'),
        ];
    }

    /**
     * Runs the middlewares around every route, the first one outermost. The call of a tool passes them as a request to
     * `/mcp`: guard some of the routes with a {@see Route::group()}, never by their path here.
     *
     * @param Middleware ...$middlewares
     */
    public function use(string|MiddlewareInterface ...$middlewares): self
    {
        $this->dispatcher->use(...$middlewares);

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
     * Serves the routes of each domain under the prefix of a version, `/v1`.
     *
     * @param list<Route|Group> ...$domains
     */
    public function version(int $version, array ...$domains): self
    {
        $this->router->declare($version);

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
     * The files of `database/seeds` that `orbel db seed` runs, in order: `$app->seeds('users')` for `users.php`.
     */
    public function seeds(string ...$names): self
    {
        $this->seeds = [...$this->seeds, ...array_values($names)];

        return $this;
    }

    /**
     * Runs the seeds, and tells how many rows each one added. When a row is refused, none is stored.
     *
     * @return array<string, int>
     */
    public function seed(): array
    {
        $files = array_map(
            fn(string $name): string => sprintf('%s/database/seeds/%s.php', $this->folder, $name),
            $this->seeds,
        );

        return $this->container->make(Database::class)->transaction(function () use ($files): array {
            $seeder = new Seeder();

            foreach ($files as $file) {
                $this->plant(PhpFile::closure($file, self::SEED), $seeder);
            }

            return $seeder->counts;
        });
    }

    /**
     * Stops the start of an API that cannot keep the answers of its `idempotent()` routes.
     *
     * @internal
     *
     * @throws LogicException when their table is not there
     */
    public function checkKeys(): void
    {
        if (array_any($this->router->endpoints, static fn(Endpoint $one): bool => $one->route->isIdempotent)) {
            $this->container->make(Keys::class)->check();
        }
    }

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->dispatcher->handle($request);
    }

    /**
     * The database of the API, with the folder of its migrations.
     *
     * @internal
     */
    public function migrator(): Migrator
    {
        $folder = $this->folder . '/database/migrations';

        return new Migrator($this->container->make(Database::class), $folder);
    }

    /**
     * Runs a seed with the services that it names by their type.
     */
    private function plant(Closure $seed, Seeder $seeder): void
    {
        $services = array_map(
            fn(ReflectionParameter $parameter): mixed => (string) $parameter->getType() === Seeder::class
                ? $seeder
                : $this->container->get((string) $parameter->getType()),
            new ReflectionFunction($seed)->getParameters(),
        );

        $seed(...$services);
    }
}
