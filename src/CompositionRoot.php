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
use Orbel\Discovery\ProjectFolder;
use Orbel\Discovery\ProjectNeeds;
use Orbel\Http\Client\Breaker;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\HttpClient;
use Orbel\Http\Server\ActionRunner;
use Orbel\Http\Server\App;
use Orbel\Http\Server\Endpoints;
use Orbel\Http\Server\Idempotency;
use Orbel\Http\Server\Middlewares;
use Orbel\Http\Server\Origins;
use Orbel\Http\Server\Proxies;
use Orbel\Http\Server\RateLimiter;
use Orbel\Http\Server\Readiness;
use Orbel\Http\Server\Server;
use Orbel\Observability\Log;
use Orbel\Observability\PsrLogger;
use Orbel\Observability\StartStep;
use Orbel\Observability\Steps;
use Orbel\Persistence\Database;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Reads;
use Orbel\Persistence\ReadSide;
use Orbel\Persistence\SqlUnitOfWork;
use Orbel\Persistence\Transaction;
use Orbel\Routing\Feature;
use Orbel\Routing\Features;
use Orbel\Routing\FeatureState;
use Orbel\Routing\FeatureStore;
use Orbel\Routing\Router;
use Orbel\Routing\RouteTransaction;
use Orbel\Security\CallerCheck;
use Orbel\Security\Crypt;
use Orbel\Security\PrivateFolder;
use Orbel\Security\Servers;
use Orbel\Security\SessionFactory;
use Orbel\Security\Sessions;
use Orbel\Security\SessionView;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/** @internal */
final readonly class CompositionRoot
{
    private Transaction $transaction;

    private ProjectDatabases $databases;

    private ReadSide $reads;

    private ProjectNeeds $needs;

    public function __construct(private Settings $settings, private ProjectFolder $project)
    {
        $this->needs = new ProjectNeeds($settings, $project);
        $this->databases = new ProjectDatabases($settings, $project, $this->needs);
        $this->transaction = new Transaction($this->databases->main);
        $this->reads = new ReadSide($this->databases->main, $this->databases->replica(), $this->transaction);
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
            'migrate' => static fn(): Command => new MigrateCommand($root()->databases->migrations()),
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
            new Servers($this->transaction)->refresh(...),
            $this->reads->stopWaiting(...),
            $this->settings->isLocal(),
            Proxies::at($this->settings->trustedProxies()),
            Origins::of($this->settings->allowedOrigins()),
        );
    }

    public function app(Steps $start): App
    {
        $mappings = $this->mappings();
        $start->enter(StartStep::Assembly);
        $this->startFacades();
        $clock = new SystemClock();
        $sessions = $this->sessions($clock);
        $isIdempotent = $this->settings->isIdempotencyEnabled();
        $idempotency = $isIdempotent ? new Idempotency($this->transaction, $clock) : null;
        $features = new Features($this->reads, $this->settings->isLocal() ? FeatureState::on() : FeatureState::off());
        $endpoints = $this->endpoints($this->container($mappings, $sessions, $clock));
        $start->enter(StartStep::Checks);

        return new App(
            new Router($this->needs->routes, $features),
            $endpoints,
            new ActionRunner(new RouteTransaction($this->transaction, $this->reads), $idempotency),
            new Readiness($this->reads, $this->databases->migrations(), $this->databases->databaseCheck()),
            new CallerCheck($clock, $this->needs->opensSessions ? $sessions->stored : null),
            $this->rateLimiter(),
            Origins::of($this->settings->allowedOrigins()),
        );
    }

    private function endpoints(Container $container): Endpoints
    {
        $globalMiddlewares = Middlewares::of($this->needs->globalMiddlewares, $container->get(...));

        return new Endpoints($this->needs->routes, $container->get(...), $globalMiddlewares);
    }

    private function rateLimiter(): RateLimiter
    {
        $settings = $this->settings;

        return RateLimiter::inDatabase($this->transaction, $settings->requestsPerMinute(), $settings->signInsPerIp());
    }

    private function sessions(ClockInterface $clock): SessionFactory
    {
        $settings = $this->settings;

        return new SessionFactory(
            $this->transaction,
            $this->reads,
            $clock,
            $settings->sessionDays(),
            $settings->sessionsPerUser(),
        );
    }

    private function startFacades(): void
    {
        Crypt::start($this->needs->encryptionKeys());
        Http::start(new HttpClient(
            $this->settings->allowedPrivateHosts(),
            fn(): bool => $this->transaction->isOpen,
            Log::traceparent(...),
            new Breaker(),
        ));

        if ($this->project->calls('Security', 'Password')) {
            PrivateFolder::in(sys_get_temp_dir());
        }
    }

    /** A mistake of the project is seen now: the server would show it at each request. */
    private function serveCommand(): ServeCommand
    {
        $this->server(Steps::ofAStart());

        $check = $this->databases->databaseCheck();

        return new ServeCommand($this->settings, $check, "{$this->project->root}/public");
    }

    private function featureCommand(): FeatureCommand
    {
        $this->databases->databaseCheck()->refuseMissingTable();
        $clock = new SystemClock();
        $store = new FeatureStore($this->transaction, $clock);

        return new FeatureCommand($store, Feature::namesIn($this->needs->routes), $clock);
    }

    private function runAction(): RunAction
    {
        $this->databases->databaseCheck()->refuseMissingTable();
        $this->startFacades();
        $clock = new SystemClock();
        $container = $this->container($this->mappings(), $this->sessions($clock), $clock);
        $action = fn(string $name): object => $container->get($this->project->action($name));
        $transaction = new RouteTransaction($this->transaction, $this->reads);

        return new RunAction($action, $this->needs->routes, $transaction, $clock);
    }

    private function mappings(): Mappings
    {
        $classes = ProjectClasses::andWhatTheyName([...$this->project->classes(), SessionView::class]);
        ProjectClasses::readAtTheStart($classes);

        return new Mappings($classes);
    }

    private function container(Mappings $mappings, SessionFactory $sessions, ClockInterface $clock): Container
    {
        $reads = new Reads($this->reads, $this->databases->main->engine, $mappings);

        return new Container($this->project, [
            Database::class => new Database($this->transaction, $mappings),
            Reads::class => $reads,
            UnitOfWork::class => new SqlUnitOfWork($this->transaction),
            ClockInterface::class => $clock,
            LoggerInterface::class => new PsrLogger(),
            ...$sessions->coreActions($reads),
        ], [Sessions::class => $sessions->sessionsFor(...)]);
    }
}
