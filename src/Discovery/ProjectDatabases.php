<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Config\SettingName;
use Orbel\Config\Settings;
use Orbel\Persistence\Connection;
use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Migration\MigrationFolder;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Persistence\Migration\TableModel;

/** @internal */
final readonly class ProjectDatabases
{
    public Connection $main;

    public function __construct(private Settings $settings, private ProjectFolder $project)
    {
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

    /** @param list<TableModel> $tables the ones of the core that this project uses */
    public function migrations(array $tables): Migrations
    {
        return Migrations::of($this->main, new MigrationFolder($this->project->root, $tables));
    }

    private function open(SettingName $setting, string $url): Connection
    {
        // A worker does not start in the folder of the project.
        $address = DatabaseUrl::inProject($url, $this->project->root);

        return new Connection(DatabaseUrl::engine($setting->value, $address, $this->settings->allowedPrivateHosts()));
    }
}
