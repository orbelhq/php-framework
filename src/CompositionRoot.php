<?php

declare(strict_types=1);

namespace Orbel;

use Closure;
use Orbel\Application\UnitOfWork;
use Orbel\Application\ViewFields;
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
use Orbel\Domain\ValueFields;
use Orbel\Http\Server\ActionRunner;
use Orbel\Http\Server\App;
use Orbel\Http\Server\Endpoints;
use Orbel\Http\Server\Idempotency;
use Orbel\Http\Server\Middlewares;
use Orbel\Http\Server\Proxies;
use Orbel\Http\Server\RateLimiter;
use Orbel\Http\Server\Readiness;
use Orbel\Http\Server\Server;
use Orbel\Observability\PsrLogger;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Database;
use Orbel\Persistence\DatabaseCheck;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Migration\Migrations;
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

    private ProjectNeeds $needs;

    public function __construct(private Settings $settings, private ProjectFolder $project)
    {
        $this->databases = new ProjectDatabases($settings, $project);
        $this->transaction = new Transaction($this->databases->main);
        $this->needs = new ProjectNeeds($settings, $project);
    }

    /** @return array<string, Closure(): Command> by name: only the one that is asked reads the settings */
    public static function commands(Settings $settings, ProjectFolder $project): array
    {
        $root = static function () use ($settings, $project): self {
            $settings->check();
            Proxies::at($settings->trustedProxies());

            return new self($settings, $project);
        };

        return [
            'serve' => static fn(): Command => $root()->serveCommand(),
            'migrate' => static fn(): Command => new MigrateCommand($root()->migrations()),
            'backup' => static fn(): Command => new BackupCommand($root()->backupFiles()),
            'restore' => static fn(): Command => new RestoreCommand($root()->backupFiles()),
            'feature' => static fn(): Command => $root()->featureCommand(),
            'run' => static fn(): Command => $root()->runAction(),
        ];
    }

    public function server(): Server
    {
        $proxies = Proxies::at($this->settings->trustedProxies());
        $reads = $this->reads();
        $handle = $this->appThatReads($reads)->handle(...);

        return new Server(
            $handle,
            new Servers($this->transaction)->refresh(...),
            $reads->stopWaiting(...),
            $this->settings->isLocal(),
            $proxies,
        );
    }

    public function app(): App
    {
        return $this->appThatReads($this->reads());
    }

    private function reads(): ReadSide
    {
        return new ReadSide($this->databases->main, $this->databases->replica(), $this->transaction);
    }

    private function appThatReads(ReadSide $reads): App
    {
        $this->startSecurity();
        $clock = new SystemClock();
        $sessions = $this->sessions($reads, $clock);
        $isIdempotent = $this->settings->isIdempotencyEnabled();
        $idempotency = $isIdempotent ? new Idempotency($this->transaction, $clock) : null;
        $features = new Features($reads, $this->settings->isLocal() ? FeatureState::on() : FeatureState::off());
        $build = $this->container($reads, $sessions, $clock)->get(...);

        return new App(
            new Router($this->needs->routes, $features),
            new Endpoints($this->needs->routes, $build),
            new ActionRunner(new RouteTransaction($this->transaction, $reads), $idempotency),
            new Readiness($reads, $this->migrations(), $this->databaseCheck()),
            new CallerCheck($clock, $this->needs->opensSessions ? $sessions->stored : null),
            $this->rateLimiter(),
            Middlewares::of($this->needs->globalMiddlewares, $build),
        );
    }

    private function rateLimiter(): RateLimiter
    {
        $settings = $this->settings;

        return RateLimiter::inDatabase($this->transaction, $settings->requestsPerMinute(), $settings->signInsPerIp());
    }

    private function sessions(ReadSide $reads, ClockInterface $clock): SessionFactory
    {
        $settings = $this->settings;

        return new SessionFactory(
            $this->transaction,
            $reads,
            $clock,
            $settings->sessionDays(),
            $settings->sessionsPerUser(),
        );
    }

    private function startSecurity(): void
    {
        Crypt::start($this->needs->encryptionKeys());

        if ($this->project->calls('Security', 'Password')) {
            PrivateFolder::in(sys_get_temp_dir());
        }
    }

    /** A mistake of the project is seen now: the server would show it at each request. */
    private function serveCommand(): ServeCommand
    {
        $this->server();

        return new ServeCommand($this->settings, $this->databaseCheck(), "{$this->project->root}/public");
    }

    private function featureCommand(): FeatureCommand
    {
        $this->databaseCheck()->refuseMissingTable();
        $clock = new SystemClock();

        $store = new FeatureStore($this->transaction, $clock);

        return new FeatureCommand($store, Feature::namesIn($this->needs->routes), $clock);
    }

    private function runAction(): RunAction
    {
        $this->databaseCheck()->refuseMissingTable();
        $this->startSecurity();
        $reads = $this->reads();
        $clock = new SystemClock();
        $container = $this->container($reads, $this->sessions($reads, $clock), $clock);
        $action = fn(string $name): object => $container->get($this->project->action($name));

        return new RunAction($action, $this->needs->routes, new RouteTransaction($this->transaction, $reads), $clock);
    }

    private function migrations(): Migrations
    {
        return $this->databases->migrations($this->needs->tables());
    }

    private function backupFiles(): BackupFiles
    {
        return new BackupFiles($this->databases->main->engine->backup(), new SystemClock());
    }

    private function databaseCheck(): DatabaseCheck
    {
        return new DatabaseCheck($this->databases->main, $this->migrations());
    }

    private function container(ReadSide $source, SessionFactory $sessions, ClockInterface $clock): Container
    {
        $mappings = new Mappings($this->readClasses());
        $reads = new Reads($source, $this->databases->main->engine, $mappings);

        return new Container($this->project, [
            Database::class => new Database($this->transaction, $mappings),
            Reads::class => $reads,
            UnitOfWork::class => new SqlUnitOfWork($this->transaction),
            ClockInterface::class => $clock,
            LoggerInterface::class => new PsrLogger(),
            ...$sessions->coreActions($reads),
        ], [Sessions::class => $sessions->sessionsFor(...)]);
    }

    /**
     * A request finds what the core knows of each class, and reads none (I5).
     *
     * @return list<class-string>
     */
    private function readClasses(): array
    {
        $classes = ProjectClasses::andWhatTheyName([...$this->project->classes(), SessionView::class]);
        ViewFields::readAtTheStart($classes);
        ValueFields::readAtTheStart($classes);

        return $classes;
    }
}
