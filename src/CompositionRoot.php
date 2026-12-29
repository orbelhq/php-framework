<?php

declare(strict_types=1);

namespace Orbel;

use Closure;
use LogicException;
use Orbel\Action\UnitOfWork;
use Orbel\Clock\SystemClock;
use Orbel\Config\Settings;
use Orbel\Console\BackupCommand;
use Orbel\Console\Command;
use Orbel\Console\FeatureCommand;
use Orbel\Console\MigrateCommand;
use Orbel\Console\RestoreCommand;
use Orbel\Console\ServeCommand;
use Orbel\Container\Container;
use Orbel\Discovery\ProjectFolder;
use Orbel\Http\Server\ActionRunner;
use Orbel\Http\Server\App;
use Orbel\Http\Server\Endpoints;
use Orbel\Http\Server\Idempotency;
use Orbel\Http\Server\Proxies;
use Orbel\Http\Server\Readiness;
use Orbel\Http\Server\Server;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Connection;
use Orbel\Persistence\Database;
use Orbel\Persistence\DatabaseCheck;
use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Migration\MigrationFolder;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Persistence\Reads;
use Orbel\Persistence\ReadSide;
use Orbel\Persistence\SqlUnitOfWork;
use Orbel\Persistence\Transaction;
use Orbel\Routing\Features;
use Orbel\Routing\FeatureState;
use Orbel\Routing\FeatureStore;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class CompositionRoot
{
    private Transaction $transaction;

    private Connection $main;

    /** @var list<Route> */
    private array $routes;

    public function __construct(private Settings $settings, private ProjectFolder $project)
    {
        $this->main = $this->open('DATABASE_URL');
        $this->transaction = new Transaction($this->main);
        $this->routes = $project->routes();
    }

    /** @return array<string, Closure(): Command> by name: a wrong setting only stops the one that is asked */
    public static function commands(Settings $settings, ProjectFolder $project): array
    {
        $root = static fn(): self => new self($settings, $project);

        return [
            'serve' => static fn(): Command => $root()->serveCommand(),
            'migrate' => static fn(): Command => new MigrateCommand($root()->migrations()),
            'backup' => static fn(): Command => new BackupCommand($root()->backupFiles()),
            'restore' => static fn(): Command => new RestoreCommand($root()->backupFiles()),
            'feature' => static fn(): Command => $root()->featureCommand(),
        ];
    }

    public function server(): Server
    {
        $proxies = Proxies::at($this->settings->trustedProxies());

        return new Server($this->app()->handle(...), $this->settings->isLocal(), $proxies);
    }

    public function app(): App
    {
        $clock = new SystemClock();
        $reads = new ReadSide($this->main, $this->replica(), $this->transaction);
        $isIdempotent = $this->settings->isIdempotencyEnabled();
        $idempotency = $isIdempotent ? new Idempotency($this->transaction, $clock) : null;
        $features = new Features($reads, $this->settings->isLocal() ? FeatureState::on() : FeatureState::off());

        return new App(
            new Router($this->routes, $features),
            new Endpoints($this->routes, $this->container($reads, $clock)->get(...)),
            new ActionRunner($this->transaction, $reads, $idempotency),
            new Readiness($reads, Migrations::of($this->main, $this->folder())),
            $clock,
        );
    }

    /** A mistake of the project is seen now: the server would show it at each request. */
    private function serveCommand(): ServeCommand
    {
        $this->settings->check();
        $this->server();
        $this->migrations();

        return new ServeCommand($this->settings, $this->databaseCheck(), "{$this->project->root}/public");
    }

    private function featureCommand(): FeatureCommand
    {
        $this->databaseCheck()->refuseMissingTable();
        $clock = new SystemClock();

        return new FeatureCommand(new FeatureStore($this->transaction, $clock), $this->features(), $clock);
    }

    private function migrations(): Migrations
    {
        return Migrations::of($this->connection('MIGRATE_DATABASE_URL'), $this->folder());
    }

    private function backupFiles(): BackupFiles
    {
        return new BackupFiles($this->connection('MIGRATE_DATABASE_URL')->engine->backup(), new SystemClock());
    }

    private function databaseCheck(): DatabaseCheck
    {
        return new DatabaseCheck($this->main, Migrations::of($this->main, $this->folder()));
    }

    /** @return list<string> */
    private function features(): array
    {
        $names = array_map(static fn(Route $route): ?string => $route->feature?->name, $this->routes);

        return array_values(array_unique(array_filter($names, is_string(...))));
    }

    /** The project holds the tables of the core that it uses, and no other one (K18). */
    private function folder(): MigrationFolder
    {
        return new MigrationFolder($this->project->root, [
            TableModel::TransactionLocks,
            ...($this->settings->isIdempotencyEnabled() ? [TableModel::IdempotencyKeys] : []),
            ...($this->features() === [] ? [] : [TableModel::FeatureFlags]),
        ]);
    }

    private function container(ReadSide $reads, ClockInterface $clock): Container
    {
        $mappings = new Mappings();

        return new Container($this->project, [
            Database::class => new Database($this->transaction, $mappings),
            Reads::class => new Reads($reads, $this->main->engine, $mappings),
            UnitOfWork::class => new SqlUnitOfWork($this->transaction),
            ClockInterface::class => $clock,
        ]);
    }

    private function replica(): Connection
    {
        $replica = $this->connection('DATABASE_READ_URL');
        $names = [$replica->engine->name(), $this->main->engine->name()];

        if ($names[0] !== $names[1]) {
            throw new LogicException(
                "DATABASE_READ_URL is {$names[0]} and DATABASE_URL is {$names[1]}. A copy has the same type (D17).",
            );
        }

        return $replica;
    }

    /** A worker never holds two connections to the same database (P17). */
    private function connection(string $setting): Connection
    {
        $isMain = $this->settings->database($setting) === $this->settings->database('DATABASE_URL');

        return $isMain ? $this->main : $this->open($setting);
    }

    private function open(string $setting): Connection
    {
        // A worker does not start in the folder of the project.
        $start = "sqlite:{$this->project->root}/";
        $address = (string) preg_replace('#\Asqlite:(?://(?!/))?(?!/)#', $start, $this->settings->database($setting));

        return new Connection(DatabaseUrl::engine($setting, $address, $this->settings->allowedPrivateHosts()));
    }
}
