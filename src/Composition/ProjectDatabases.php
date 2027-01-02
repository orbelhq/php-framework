<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Orbel\Application\UnitOfWork;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Config\CoreSettings;
use Orbel\Config\SettingName;
use Orbel\Files\Filesystem\S3BackupStore;
use Orbel\Files\Filesystem\S3Bucket;
use Orbel\Files\Filesystem\S3Client;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Server\Endpoint\RouteTime;
use Orbel\Http\Server\Endpoint\UninterruptedUnitOfWork;
use Orbel\Jobs\Events\EventMetrics;
use Orbel\Jobs\Events\SqlOutbox;
use Orbel\Jobs\Queue\StoredJobs;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Tracing\Tracer;
use Orbel\Persistence\Backup\BackupAges;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Backup\BackupFolder;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\DatabaseCheck;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Connection\ReadSide;
use Orbel\Persistence\Migration\MigrationFolder;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Persistence\Transaction\SqlUnitOfWork;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Routing\RouteTransaction;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class ProjectDatabases
{
    public Connection $main;

    public Transaction $transaction;

    public ReadSide $reads;

    public Metrics $metrics;

    public CallTime $callTime;

    public RouteTime $routeTime;

    public function __construct(
        private CoreSettings $settings,
        private ProjectFolder $project,
        private ProjectNeeds $needs,
        private Substitutes $substitutes,
        public Tracer $tracer,
    ) {
        $this->metrics = Metrics::ofTheProgram();
        $this->callTime = new CallTime();
        $this->routeTime = new RouteTime($this->callTime);
        $this->main = $this->open(SettingName::DatabaseUrl, $settings->databaseUrl());
        $this->transaction = new Transaction($this->main, $this->routeTime->duringCommit(...));
        $this->reads = new ReadSide($this->main, $this->replica(), $this->transaction);
    }

    /** A worker never holds two connections to the same database (P17). */
    private function replica(): Connection
    {
        if ($this->settings->replicaUrl() === $this->settings->databaseUrl()) {
            return $this->main;
        }

        return $this->open(SettingName::DatabaseReplicaUrl, $this->settings->replicaUrl());
    }

    public function routeTransaction(): RouteTransaction
    {
        return new RouteTransaction($this->transaction, $this->reads);
    }

    public function unitOfWork(): UnitOfWork
    {
        return new UninterruptedUnitOfWork(new SqlUnitOfWork($this->transaction), $this->routeTime);
    }

    public function migrations(): Migrations
    {
        $folder = new MigrationFolder($this->project->root, $this->needs->tables(), $this->substitutes->tables);

        return Migrations::of($this->main, $folder);
    }

    public function databaseCheck(): DatabaseCheck
    {
        return new DatabaseCheck($this->main, $this->reads, $this->migrations());
    }

    public function outbox(): SqlOutbox
    {
        return new SqlOutbox($this->transaction, $this->needs->listeners, new EventMetrics($this->metrics));
    }

    public function storedJobs(): StoredJobs
    {
        return new StoredJobs($this->reads, $this->main->engine);
    }

    public function backupFiles(ClockInterface $clock): BackupFiles
    {
        return new BackupFiles($this->main->engine->backup(), $this->backupFolder(), $clock, $this->backupStore());
    }

    public function backupAges(ClockInterface $clock): BackupAges
    {
        return new BackupAges($this->backupFolder(), $this->main->engine->backup(), $clock);
    }

    private function backupFolder(): BackupFolder
    {
        return new BackupFolder("{$this->project->root}/backups");
    }

    private function backupStore(): ?S3BackupStore
    {
        $s3 = $this->settings->stores->s3OfTheBackups();

        return $s3 === null
            ? null
            : new S3BackupStore(new S3Bucket(new S3Client($s3, $this->settings->allowedPrivateHosts())));
    }

    private function open(SettingName $setting, string $url): Connection
    {
        // A worker does not start in the folder of the project.
        $address = DatabaseUrl::inProject($url, $this->project->root);

        $engine = DatabaseUrl::engine($setting->value, $address, $this->settings->allowedPrivateHosts());

        return new Connection(($this->substitutes->engine)($engine), $this->metrics, $this->tracer);
    }
}
