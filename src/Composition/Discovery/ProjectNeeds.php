<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery;

use LogicException;
use Orbel\Composition\Package\InstalledPackages;
use Orbel\Composition\Package\Packages;
use Orbel\Config\CoreSettings;
use Orbel\Http\Webhooks\SendingJob;
use Orbel\Http\Webhooks\WebhookGone;
use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\Events\Listeners;
use Orbel\Jobs\Scheduling\Schedules;
use Orbel\Notifications\DeclaredChannels;
use Orbel\Notifications\NotificationJobs;
use Orbel\Notifications\Push\DeviceRoutes;
use Orbel\Notifications\PushAddresses;
use Orbel\Persistence\Migration\RequiredTable;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Routing\Features\Feature;
use Orbel\Routing\Route;
use Orbel\Routing\RouteFile;
use Orbel\Routing\SessionRoutes;
use Orbel\Security\ApiKeys\ApiKeyRoutes;
use Orbel\Security\Guard;

/**
 * What a project uses of the core, and so what it must have.
 *
 * @internal
 */
final readonly class ProjectNeeds
{
    public bool $usesSessions;

    public bool $checksPasswords;

    public bool $sendsWebhooks;

    public bool $storesFiles;

    public bool $acceptsApiKeys;

    public bool $acceptsSignedRequests;

    /** @var list<class-string> what recognizes callers in the project */
    public array $ownCallers;

    public AccountClasses $accountClasses;

    /** @var ?class-string<PushAddresses> null when the core keeps the devices */
    public ?string $pushAddresses;

    /** @var list<Route> with the ones that the core adds */
    public array $routes;

    /** @var list<string> the names of the feature flags that the routes ask */
    public array $features;

    /** @var list<class-string> in the order of the request */
    public array $globalMiddlewares;

    /** The ones that the project uses. */
    public Packages $packages;

    public DeclaredChannels $channels;

    /** With one for each channel of a notification. */
    public Listeners $listeners;

    public Schedules $schedules;

    public function __construct(private CoreSettings $settings, private ProjectFolder $project)
    {
        $this->checksPasswords = $project->calls('Security', 'Password');
        $this->sendsWebhooks = $project->calls('Http\Webhooks', 'Webhooks');
        $this->storesFiles = self::usesFiles($project);
        $this->accountClasses = new AccountClasses($project);
        $this->pushAddresses = $project->ownClassOf(PushAddresses::class, 'B33');
        $entryPoints = new EntryPoints($project->root, InstalledPackages::classes());
        $files = $entryPoints->routeFiles();
        $routes = array_merge(...array_column($files, 'routes'));
        $this->packages = $entryPoints->packages($settings, $routes);
        $this->usesSessions = $this->packages->useSessions() || $project->calls('Security', 'Sessions');
        $this->channels = $entryPoints->channels();
        $routes = $this->packages->addRoutesTo($routes);
        $this->globalMiddlewares = self::globalMiddlewares($files);
        $this->acceptsApiKeys = ApiKeyRoutes::areNeededBy($routes);
        $this->acceptsSignedRequests = ApiKeyRoutes::acceptSignedRequests($routes);
        $this->ownCallers = ApiKeyRoutes::callersOfTheProject($routes);
        $this->routes = $this->withRoutesOfTheCore($routes);
        $this->features = Feature::namesIn($this->routes);
        $this->listeners = $this->listeners($entryPoints);
        $this->schedules = Schedules::of($entryPoints->schedules(), $this->listeners);
    }

    private static function usesFiles(ProjectFolder $project): bool
    {
        return $project->calls('Files', 'Files')
            || $project->calls('Files', 'UploadedFile')
            || $project->calls('Domain', 'FileId');
    }

    /**
     * @param list<Route> $routes the ones of the project
     * @return list<Route>
     */
    private function withRoutesOfTheCore(array $routes): array
    {
        ApiKeyRoutes::refuseTwoWays($routes);

        if ($this->packages->useOutsideAccounts()) {
            OutsideAccountCheck::check($this, $routes);

            return $routes;
        }

        $routes = $this->keepsDevices() ? DeviceRoutes::addTo($routes) : $routes;

        if (SessionRoutes::isSignInAmong($routes)) {
            return SessionRoutes::addTo(ApiKeyRoutes::addTo($routes));
        }

        $isForSessions = static fn(Route $route): bool => ApiKeyRoutes::callersOfTheProject([$route]) === [];
        SessionRoutes::refuseUnreachable(array_values(array_filter($routes, $isForSessions)));

        return $routes;
    }

    /** @return list<class-string<Guard>> what can choose the callers of a feature, when a route has one (E15) */
    public function guards(): array
    {
        return $this->features === [] ? [] : $this->project->guards();
    }

    /** @return list<Route> the ones that an AI can use */
    public function tools(): array
    {
        return array_values(array_filter($this->routes, static fn(Route $route): bool => $route->tool !== null));
    }

    /** For the push notifications of the project. */
    public function keepsDevices(): bool
    {
        return $this->pushAddresses === null && $this->channels->pushCompanies() !== null;
    }

    private function listeners(EntryPoints $entryPoints): Listeners
    {
        return Listeners::of(
            NotificationJobs::of([...$entryPoints->listeners(), ...$this->packages->listeners()]),
            $this->project->events(),
            [...($this->sendsWebhooks ? [WebhookGone::class] : []), ...$this->packages->events()],
        );
    }

    /** @return list<DeclaredJob> what the queue can hold */
    public function jobs(): array
    {
        return [...$this->listeners->all(), ...$this->jobsOfTheCore(), ...$this->schedules->jobs()];
    }

    /** @return list<DeclaredJob> */
    public function jobsOfTheCore(): array
    {
        return $this->sendsWebhooks ? [SendingJob::declared()] : [];
    }

    /** @return list<RequiredTable> the project holds the tables that it uses, and no other one (K18) */
    public function tables(): array
    {
        return [...$this->tablesOfTheCore(), ...$this->packages->tables()];
    }

    /** @return list<TableModel> */
    public function tablesOfTheCore(): array
    {
        return [
            ...TableModel::OF_EVERY_PROJECT,
            ...($this->settings->stores->keepsKeysInDatabase() ? [TableModel::IdempotencyKeys] : []),
            ...($this->settings->stores->cache() === 'database' ? [TableModel::Cache] : []),
            ...($this->features === [] ? [] : [TableModel::FeatureFlags]),
            ...($this->receivesWebhooks() ? [TableModel::ReceivedWebhooks] : []),
            ...($this->acceptsApiKeys ? [TableModel::ApiKeys] : []),
            ...($this->acceptsSignedRequests ? [TableModel::SignatureNonces] : []),
            ...($this->storesFiles ? [TableModel::StoredFiles] : []),
            ...$this->tablesOfTheJobs(),
            ...($this->usesSessions ? $this->tablesOfTheSessions() : []),
        ];
    }

    /** @return list<TableModel> */
    private function tablesOfTheJobs(): array
    {
        return [
            ...($this->jobs() === [] ? [] : [TableModel::BackgroundJobs]),
            ...($this->keepsDevices() ? [TableModel::PushDevices] : []),
        ];
    }

    private function receivesWebhooks(): bool
    {
        return array_any($this->routes, static fn(Route $route): bool => $route->webhook !== null);
    }

    /** @return list<TableModel> */
    private function tablesOfTheSessions(): array
    {
        return [
            ...($this->settings->stores->keepsSessionsInRedis() ? [] : [TableModel::UserSessions]),
            TableModel::SessionRevocations,
            TableModel::SessionStore,
            TableModel::PendingSignIns,
            TableModel::MfaEnrollments,
        ];
    }

    /** @return list<string> the keys of `Crypt`, that a project gives as soon as it needs one */
    public function encryptionKeys(): array
    {
        $keys = $this->settings->encryptionKeys();

        if ($keys === [] && ($this->acceptsSignedRequests || $this->project->calls('Security', 'Crypt'))) {
            throw new LogicException(
                'This project uses Crypt or SignedRequests, and ENCRYPTION_KEY is missing. '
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
