<?php

declare(strict_types=1);

namespace Orbel\Container;

use LogicException;
use Orbel\Action\UnitOfWork;
use Orbel\Config\Settings;
use Orbel\Http\Idempotency;
use Orbel\Http\Readiness;
use Orbel\Persistence\Backup;
use Orbel\Persistence\Connection;
use Orbel\Persistence\Database;
use Orbel\Persistence\DatabaseCheck;
use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Mappings;
use Orbel\Persistence\MigrationFolder;
use Orbel\Persistence\Migrations;
use Orbel\Persistence\Reads;
use Orbel\Persistence\ReadSide;
use Orbel\Persistence\SqlUnitOfWork;
use Orbel\Persistence\Transaction;
use Orbel\Routing\App;
use Orbel\Routing\Execution;
use Orbel\Routing\Features;
use Orbel\Routing\FeatureState;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class CompositionRoot
{
    public Transaction $transaction;

    private Connection $main;

    /** @var list<Route> */
    private array $routes;

    public function __construct(private Settings $settings, private Project $project)
    {
        $this->main = $this->open('DATABASE_URL');
        $this->transaction = new Transaction($this->main);
        $this->routes = $project->routes();
    }

    public function app(): App
    {
        $clock = new SystemClock();
        $reads = new ReadSide($this->main, $this->replica(), $this->transaction);
        $features = new Features($reads, $this->settings->isLocal() ? FeatureState::on() : FeatureState::off());

        return new App(
            new Router($this->routes, $this->container($reads, $clock)->get(...), $features),
            new Execution($this->transaction, $reads, new Idempotency($this->transaction, $clock)),
            new Readiness($reads, Migrations::of($this->main, $this->folders())),
            $clock,
        );
    }

    public function migrations(): Migrations
    {
        return Migrations::of($this->connection('MIGRATE_DATABASE_URL'), $this->folders());
    }

    public function backup(): Backup
    {
        return $this->connection('MIGRATE_DATABASE_URL')->engine->backup();
    }

    /** @return list<string> */
    public function features(): array
    {
        $names = array_map(static fn(Route $route): ?string => $route->feature?->name, $this->routes);

        return array_values(array_unique(array_filter($names, is_string(...))));
    }

    public function databaseCheck(): DatabaseCheck
    {
        return new DatabaseCheck($this->main, Migrations::of($this->main, $this->folders()));
    }

    /** @return list<MigrationFolder> a table that no route needs is not created (E13) */
    private function folders(): array
    {
        $optional = $this->features() === [] ? [] : [MigrationFolder::ofTheFeatures()];

        return [MigrationFolder::ofTheKernel(), ...$optional, MigrationFolder::ofTheProject($this->project->root)];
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
