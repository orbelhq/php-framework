<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use Orbel\ApiKeys\ApiKeyPrefix;
use Orbel\ApiKeys\ApiKeys;
use Orbel\ApiKeys\CreateApiKey;
use Orbel\ApiKeys\ListApiKeys;
use Orbel\ApiKeys\RevokeApiKey;
use Orbel\ApiKeys\RevokeApiKeys;
use Orbel\Application\UnitOfWork;
use Orbel\Config\CoreSettings;
use Orbel\Config\Settings;
use Orbel\Notifications\RegisterDevice;
use Orbel\Observability\PsrLogger;
use Orbel\Package\ProjectServices;
use Orbel\Package\Services;
use Orbel\Persistence\Database;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Outbox;
use Orbel\Persistence\Reads;
use Orbel\Persistence\SqlUnitOfWork;
use Orbel\Security\Sessions;
use Orbel\Webhooks\SendingKeys;
use Orbel\Webhooks\SendWebhook;
use Orbel\Webhooks\Webhooks;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * What the core gives to the constructors of a project.
 *
 * @internal
 */
final readonly class ProjectObjects
{
    public function __construct(
        private CoreSettings $settings,
        private ProjectFolder $project,
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ProjectStores $stores,
        private ProjectSessions $sessions,
        private Substitutes $substitutes,
    ) {}

    /** @return array<class-string, object> */
    public function by(Mappings $mappings): array
    {
        $reads = new Reads($this->databases->reads, $this->databases->main->engine, $mappings);
        $outbox = $this->databases->outbox();

        return [
            Database::class => new Database($this->databases->transaction, $mappings, $outbox, $this->stores->files),
            Reads::class => $reads,
            UnitOfWork::class => new SqlUnitOfWork($this->databases->transaction),
            Settings::class => $this->settings->ofTheProject,
            ClockInterface::class => $this->substitutes->clock,
            LoggerInterface::class => new PsrLogger(),
            ...$this->sessions->factory->coreActions($reads),
            ...($this->needs->sendsWebhooks ? $this->sending($outbox) : []),
            ...($this->needs->acceptsApiKeys ? $this->ofTheApiKeys($reads) : []),
            ...$this->ofTheDevices(),
            ...$this->substitutes->objects,
        ];
    }

    /**
     * @param array<class-string, object> $objects the ones of the core
     * @param Closure(class-string): object $build gives a class of the project
     * @return array<class-string, object>
     */
    public function withPackages(array $objects, Closure $build): array
    {
        $ofTheTest = $this->substitutes->objects;
        $services = new Services(
            $this->databases->transaction,
            $this->databases->reads,
            $this->databases->outbox(),
            $this->stores->counters->routes,
            $this->sessions->callers,
            $this->sessions->factory->secondProofs,
            $this->services($build),
        );

        return [
            ...$this->needs->packages->addObjectsTo(array_diff_key($objects, $ofTheTest), $services),
            ...$ofTheTest,
        ];
    }

    /** @param Closure(class-string): object $build */
    private function services(Closure $build): ProjectServices
    {
        return new ProjectServices(
            fn(string $action): Sessions => $this->sessions->sessionsFor($action, $build),
            fn(string $contract, string $rule): ?object => $this->substitutes->insteadOf(
                $contract,
                $this->project->ownClassOf($contract, $rule),
                $build,
            ),
        );
    }

    /** @return array<class-string, object> what the addresses of `/v1/api-keys` do, and what a project calls */
    private function ofTheApiKeys(Reads $reads): array
    {
        $transaction = $this->databases->transaction;
        $apiKeys = new ApiKeys($transaction);
        $prefix = ApiKeyPrefix::of($this->settings->apiKeyPrefix());

        return [
            ApiKeys::class => $apiKeys,
            CreateApiKey::class => new CreateApiKey(
                $transaction,
                $this->sessions->callers,
                $prefix,
                $this->needs->acceptsSignedRequests,
            ),
            ListApiKeys::class => new ListApiKeys($reads),
            RevokeApiKey::class => new RevokeApiKey($transaction),
            RevokeApiKeys::class => new RevokeApiKeys($apiKeys),
        ];
    }

    /** @return array<class-string, object> what `POST /v1/devices` does */
    private function ofTheDevices(): array
    {
        $companies = $this->needs->channels->pushCompanies();

        return $companies === null || $this->needs->pushAddresses !== null
            ? []
            : [RegisterDevice::class => new RegisterDevice($this->sessions->devices(), $companies)];
    }

    /** @return array<class-string, object> what sends webhooks */
    private function sending(Outbox $outbox): array
    {
        $keys = SendingKeys::of($this->settings->webhookSendingKey());
        $transaction = $this->databases->transaction;

        return [
            Webhooks::class => new Webhooks($transaction, $keys),
            SendWebhook::class => new SendWebhook($keys, $transaction, $outbox),
        ];
    }

    /**
     * @param Closure(class-string): object $build gives the store that a project writes
     * @return array<class-string, object>
     */
    public function ofTheCache(Closure $build): array
    {
        return new ProjectCache(
            $this->settings->stores,
            $this->project,
            $this->databases,
            $this->stores,
            $this->substitutes,
        )->objects($build);
    }
}
