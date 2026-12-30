<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use LogicException;
use Orbel\Config\Settings;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Routing\Feature;
use Orbel\Routing\Route;
use Orbel\Routing\RouteFile;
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

    /** @var list<class-string> in the order of the request */
    public array $globalMiddlewares;

    public function __construct(private Settings $settings, ProjectFolder $project)
    {
        $this->opensSessions = $project->calls('Security', 'Sessions');
        $files = $project->routeFiles();
        $routes = array_merge(...array_column($files, 'routes'));
        $this->globalMiddlewares = self::globalMiddlewares($files);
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

    /**
     * @param list<RouteFile> $files
     * @return list<class-string>
     */
    private static function globalMiddlewares(array $files): array
    {
        $isOne = static fn(RouteFile $file): bool => $file->globalMiddlewares !== [];
        $found = array_values(array_filter($files, $isOne));

        if (count($found) > 1) {
            throw new LogicException(
                implode(' and ', array_column($found, 'name')) . ' write Route::globalMiddleware(). '
                . 'Write them all in the same file, so that their order is clear (Y5).',
            );
        }

        return $found[0]->globalMiddlewares ?? [];
    }
}
