<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use LogicException;
use Orbel\Config\CoreSettings;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Listeners;
use Orbel\Jobs\ListeningAction;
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

    public bool $checksPasswords;

    /** @var list<Route> with the ones that the core adds */
    public array $routes;

    /** @var list<string> the names of the feature flags that the routes ask */
    public array $features;

    /** @var list<class-string> in the order of the request */
    public array $globalMiddlewares;

    public Listeners $listeners;

    public function __construct(private CoreSettings $settings, private ProjectFolder $project)
    {
        $this->opensSessions = $project->calls('Security', 'Sessions');
        $this->checksPasswords = $project->calls('Security', 'Password');
        $entryPoints = new EntryPoints($project->root);
        $files = $entryPoints->routeFiles();
        $routes = array_merge(...array_column($files, 'routes'));
        $this->globalMiddlewares = self::globalMiddlewares($files);
        $this->routes = $this->opensSessions
            ? SessionRoutes::addTo($routes)
            : SessionRoutes::refuseUnreachable($routes);
        $this->features = Feature::namesIn($this->routes);
        $this->listeners = Listeners::of($entryPoints->listeners(), $project->events());
    }

    /** @return list<TableModel> the project holds the tables of the core that it uses, and no other one (K18) */
    public function tables(): array
    {
        return [
            TableModel::TransactionLocks,
            TableModel::RateLimits,
            TableModel::Locks,
            ...($this->settings->stores->keepsKeysInDatabase() ? [TableModel::IdempotencyKeys] : []),
            ...($this->settings->stores->cache() === 'database' ? [TableModel::Cache] : []),
            ...($this->features === [] ? [] : [TableModel::FeatureFlags]),
            ...($this->listeners->isEmpty() ? [] : [TableModel::BackgroundJobs]),
            ...($this->opensSessions ? $this->tablesOfTheSessions() : []),
        ];
    }

    /** @return list<TableModel> */
    private function tablesOfTheSessions(): array
    {
        return [
            ...($this->settings->stores->keepsSessionsInRedis() ? [] : [TableModel::UserSessions]),
            TableModel::SessionRevocations,
            TableModel::SessionStore,
        ];
    }

    /**
     * @param Closure(class-string): object $build
     * @return list<ListeningAction> a mistake in one of them stops the start
     */
    public function listeningActions(Closure $build): array
    {
        return array_map(
            static fn(Listen $listener): ListeningAction => ListeningAction::of($listener, $build),
            $this->listeners->all(),
        );
    }

    /** @return list<string> the keys of `Crypt`, that a project gives as soon as it uses it */
    public function encryptionKeys(): array
    {
        $keys = $this->settings->encryptionKeys();

        if ($keys === [] && $this->project->calls('Security', 'Crypt')) {
            throw new LogicException(
                'This project uses Crypt, and ENCRYPTION_KEY is missing. '
                . 'Give 32 bytes in base64, such as the ones of: openssl rand -base64 32 (J56).',
            );
        }

        return $keys;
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
