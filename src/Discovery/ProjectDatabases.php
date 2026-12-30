<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Config\SettingName;
use Orbel\Config\Settings;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Connection;
use Orbel\Persistence\DatabaseCheck;
use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Migration\MigrationFolder;
use Orbel\Persistence\Migration\Migrations;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class ProjectDatabases
{
    public Connection $main;

    public function __construct(
        private Settings $settings,
        private ProjectFolder $project,
        private ProjectNeeds $needs,
    ) {
        $this->main = $this->open(SettingName::DatabaseUrl, $settings->databaseUrl());
    }

    /** A worker never holds two connections to the same database (P17). */
    public function replica(): Connection
    {
        if ($this->settings->replicaUrl() === $this->settings->databaseUrl()) {
            return $this->main;
        }

        return $this->open(SettingName::DatabaseReplicaUrl, $this->settings->replicaUrl());
    }

    public function migrations(): Migrations
    {
        return Migrations::of($this->main, new MigrationFolder($this->project->root, $this->needs->tables()));
    }

    public function databaseCheck(): DatabaseCheck
    {
        return new DatabaseCheck($this->main, $this->migrations());
    }

    public function backupFiles(ClockInterface $clock): BackupFiles
    {
        return new BackupFiles($this->main->engine->backup(), $clock);
    }

    private function open(SettingName $setting, string $url): Connection
    {
        // A worker does not start in the folder of the project.
        $address = DatabaseUrl::inProject($url, $this->project->root);

        return new Connection(DatabaseUrl::engine($setting->value, $address, $this->settings->allowedPrivateHosts()));
    }
}
