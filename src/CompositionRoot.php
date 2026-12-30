<?php

declare(strict_types=1);

namespace Orbel;

use Closure;
use Orbel\Application\UnitOfWork;
use Orbel\Clock\SystemClock;
use Orbel\Config\Settings;
use Orbel\Console\BackupCommand;
use Orbel\Console\Command;
use Orbel\Console\FeatureCommand;
use Orbel\Console\MigrateCommand;
use Orbel\Console\RestoreCommand;
use Orbel\Console\RunAction;
use Orbel\Console\ServeCommand;
use Orbel\Container\Container;
use Orbel\Discovery\ProjectClasses;
use Orbel\Discovery\ProjectDatabases;
use Orbel\Discovery\ProjectFacades;
use Orbel\Discovery\ProjectFolder;
use Orbel\Discovery\ProjectNeeds;
use Orbel\Discovery\ProjectSessions;
use Orbel\Discovery\ProjectStores;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Server\ActionRunner;
use Orbel\Http\Server\App;
use Orbel\Http\Server\Endpoints;
use Orbel\Http\Server\Idempotency;
use Orbel\Http\Server\Middlewares;
use Orbel\Http\Server\Origins;
use Orbel\Http\Server\Proxies;
use Orbel\Http\Server\RateLimiter;
use Orbel\Http\Server\Readiness;
use Orbel\Http\Server\RedisIdempotency;
use Orbel\Http\Server\Server;
use Orbel\Http\Server\SqlIdempotency;
use Orbel\Jobs\SqlOutbox;
use Orbel\Observability\PsrLogger;
use Orbel\Observability\StartStep;
use Orbel\Observability\Steps;
use Orbel\Persistence\Database;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Reads;
use Orbel\Persistence\SqlUnitOfWork;
use Orbel\Routing\Features;
use Orbel\Routing\FeatureState;
use Orbel\Routing\FeatureStore;
use Orbel\Routing\Router;
use Orbel\Security\CallerCheck;
use Orbel\Security\Servers;
use Orbel\Security\Sessions;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/** @internal */
final readonly class CompositionRoot
{
    private ProjectDatabases $databases;

    private ProjectNeeds $needs;

    private ProjectSessions $sessions;

    private ProjectStores $stores;

    private ProjectFacades $facades;

    private ClockInterface $clock;

    public function __construct(private Settings $settings, private ProjectFolder $project)
    {
        $this->clock = new SystemClock();
        $this->needs = new ProjectNeeds($settings, $project);
        $this->databases = new ProjectDatabases($settings, $project, $this->needs);
        $this->stores = new ProjectStores($settings, $this->databases->transaction);
        $this->sessions = new ProjectSessions(
            $settings,
            $this->needs,
            $this->databases,
            $this->clock,
            $this->stores,
        );
        $this->facades = new ProjectFacades($settings, $this->needs, $this->databases, $this->stores);
    }

    public static function checkSettings(Settings $settings): void
    {
        $settings->check();
        Proxies::at($settings->trustedProxies());
        Origins::of($settings->allowedOrigins());
    }

    /** @return array<string, Closure(): Command> by name: only the one that is asked reads the settings */
    public static function commands(Settings $settings, ProjectFolder $project): array
    {
        $root = static function () use ($settings, $project): self {
            $settings->warnAboutMisspelledNames();
            self::checkSettings($settings);

            return new self($settings, $project);
        };

        return [
            'serve' => static fn(): Command => $root()->serveCommand(),
            'migrate' => static fn(): Command => $root()->migrateCommand(),
            'backup' => static fn(): Command => new BackupCommand($root()->databases->backupFiles(new SystemClock())),
            'restore' => static fn(): Command => new RestoreCommand($root()->databases->backupFiles(new SystemClock())),
            'feature' => static fn(): Command => $root()->featureCommand(),
            'run' => static fn(): Command => $root()->runAction(),
        ];
    }

    public function server(Steps $start): Server
    {
        return new Server(
            $this->app($start)->handle(...),
            new Servers($this->databases->transaction)->refresh(...),
            $this->databases->reads->stopWaiting(...),
            $this->settings->isLocal(),
            Proxies::at($this->settings->trustedProxies()),
            Origins::of($this->settings->allowedOrigins()),
        );
    }

    public function app(Steps $start): App
    {
        $mappings = ProjectClasses::mappingsOf($this->project);
        $start->enter(StartStep::Assembly);
        $callTime = new CallTime();
        $this->facades->start($callTime);
        $usualState = $this->settings->isLocal() ? FeatureState::on() : FeatureState::off();
        $features = new Features($this->databases->reads, $usualState);
        $container = $this->container($mappings);
        $endpoints = $this->endpoints($container);
        array_map($container->get(...), $this->needs->listeners->actions());
        $start->enter(StartStep::Checks);

        return new App(
            new Router($this->needs->routes, $features),
            $endpoints,
            new ActionRunner($this->databases->routeTransaction(), $this->idempotency(), $callTime),
            new Readiness($this->databases->databaseCheck(), $this->sessions->chosenStore),
            new CallerCheck($this->clock, $this->sessions->stored),
            $this->rateLimiter(),
            Origins::of($this->settings->allowedOrigins()),
        );
    }

    private function idempotency(): ?Idempotency
    {
        [$chosen, $redis] = [$this->settings->stores, $this->stores->redis];

        return match (true) {
            $chosen->keepsKeysInDatabase() => new SqlIdempotency($this->databases->transaction, $this->clock),
            $redis !== null && $chosen->keepsKeysInRedis() => new RedisIdempotency($redis),
            default => null,
        };
    }

    private function endpoints(Container $container): Endpoints
    {
        $globalMiddlewares = Middlewares::of($this->needs->globalMiddlewares, $container->get(...));

        return new Endpoints($this->needs->routes, $container->get(...), $globalMiddlewares);
    }

    private function rateLimiter(): RateLimiter
    {
        return new RateLimiter(
            $this->stores->counters,
            $this->databases->transaction,
            $this->settings->requestsPerMinute(),
            $this->settings->signInsPerIp(),
        );
    }

    /** A mistake of the project is seen now: the server would show it at each request. */
    private function serveCommand(): ServeCommand
    {
        $this->server(Steps::ofAStart());

        return new ServeCommand(
            $this->settings,
            $this->databases->databaseCheck(),
            "{$this->project->root}/public",
            $this->sessions->chosenStore,
        );
    }

    private function migrateCommand(): MigrateCommand
    {
        return new MigrateCommand($this->databases->migrations(), $this->sessions->chosenStore);
    }

    private function featureCommand(): FeatureCommand
    {
        $this->databases->databaseCheck()->refuseMissingTable();
        $store = new FeatureStore($this->databases->transaction, $this->clock);

        return new FeatureCommand($store, $this->needs->features, $this->clock);
    }

    private function runAction(): RunAction
    {
        $this->databases->databaseCheck()->refuseMissingTable();
        $this->sessions->chosenStore?->refuseChange();
        $this->facades->start(new CallTime());
        $container = $this->container(ProjectClasses::mappingsOf($this->project));
        $action = fn(string $name): object => $container->get($this->project->action($name));

        return new RunAction($action, $this->needs->routes, $this->databases->routeTransaction(), $this->clock);
    }

    private function container(Mappings $mappings): Container
    {
        $reads = new Reads($this->databases->reads, $this->databases->main->engine, $mappings);
        $outbox = new SqlOutbox($this->databases->transaction, $this->needs->listeners);

        return new Container($this->project, [
            Database::class => new Database($this->databases->transaction, $mappings, $outbox),
            Reads::class => $reads,
            UnitOfWork::class => new SqlUnitOfWork($this->databases->transaction),
            ClockInterface::class => $this->clock,
            LoggerInterface::class => new PsrLogger(),
            ...$this->sessions->factory->coreActions($reads),
        ], [Sessions::class => $this->sessions->factory->sessionsFor(...)]);
    }
}
