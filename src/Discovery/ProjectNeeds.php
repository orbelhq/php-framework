<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Config\Settings;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Routing\Feature;
use Orbel\Routing\Route;
use Orbel\Routing\SessionRoutes;

/**
 * What a project uses of the core, and so what it must have.
 *
 * @internal
 */
final readonly class ProjectNeeds
{
    public bool $opensSessions;

    /** @var list<Route> with the ones that the core adds */
    public array $routes;

    public function __construct(private Settings $settings, ProjectFolder $project)
    {
        $this->opensSessions = $project->calls('Security', 'Sessions');
        $routes = $project->routes();
        $this->routes = $this->opensSessions
            ? SessionRoutes::addTo($routes)
            : SessionRoutes::refuseUnreachable($routes);
    }

    /** @return list<TableModel> the project holds the tables of the core that it uses, and no other one (K18) */
    public function tables(): array
    {
        return [
            TableModel::TransactionLocks,
            ...($this->settings->isIdempotencyEnabled() ? [TableModel::IdempotencyKeys] : []),
            ...(Feature::namesIn($this->routes) === [] ? [] : [TableModel::FeatureFlags]),
            ...($this->opensSessions ? [TableModel::UserSessions, TableModel::SessionRevocations] : []),
        ];
    }
}
