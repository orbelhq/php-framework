<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use Orbel\Application\UnitOfWork;
use Orbel\Composition\Container\Bindings;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Composition\Package\ProjectServices;
use Orbel\Composition\Package\Services;
use Orbel\Config\CoreSettings;
use Orbel\Config\Settings;
use Orbel\Http\Webhooks\SendingKeys;
use Orbel\Http\Webhooks\SendWebhook;
use Orbel\Http\Webhooks\Webhooks;
use Orbel\Notifications\Push\RegisterDevice;
use Orbel\Observability\Logging\PsrLogger;
use Orbel\Persistence\Database;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Reads;
use Orbel\Persistence\Transaction\SqlUnitOfWork;
use Orbel\Security\ApiKeys\ApiKeyPrefix;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Security\ApiKeys\CreateApiKey;
use Orbel\Security\ApiKeys\ListApiKeys;
use Orbel\Security\ApiKeys\RevokeApiKey;
use Orbel\Security\ApiKeys\RevokeApiKeys;
use Orbel\Security\Sessions;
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
        $transaction = $this->databases->transaction;
        $outbox = $this->databases->outbox();

        return [
            Database::class => new Database($transaction, $mappings, $outbox, $this->stores->files),
            Reads::class => $this->reads($mappings),
            UnitOfWork::class => new SqlUnitOfWork($transaction),
            Settings::class => $this->settings->ofTheProject,
            ClockInterface::class => $this->substitutes->clock,
            LoggerInterface::class => new PsrLogger(),
            ...($this->needs->sendsWebhooks ? $this->webhooks() : []),
            ...($this->needs->acceptsApiKeys ? [ApiKeys::class => new ApiKeys($transaction)] : []),
            ...$this->substitutes->objects,
        ];
    }

    public function bindings(): Bindings
    {
        return Bindings::of($this->project, $this->settings->ofTheProject);
    }

    /** @return array<class-string, object> what the core calls, and gives to no class of the project */
    public function inner(Mappings $mappings): array
    {
        $reads = $this->reads($mappings);

        return [
            ...$this->sessions->factory->coreActions($reads),
            ...($this->needs->sendsWebhooks ? $this->sending() : []),
            ...($this->needs->acceptsApiKeys ? $this->ofTheApiKeys($reads) : []),
            ...$this->ofTheDevices(),
        ];
    }

    private function reads(Mappings $mappings): Reads
    {
        return new Reads($this->databases->reads, $this->databases->main->engine, $mappings);
    }

    /** @return list<class-string> */
    public function receivedFromPackages(): array
    {
        return $this->needs->packages->received();
    }

    /**
     * @param array<class-string, object> $objects the ones of the core
     * @param Closure(class-string): object $build gives a class of the project
     * @return array<class-string, object>
     */
    public function ofPackages(array $objects, Closure $build): array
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

        $new = $this->needs->packages->objects(array_diff_key($objects, $ofTheTest), $services);

        return array_diff_key($new, $ofTheTest);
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

    /** @return array<class-string, object> what the addresses of `/v1/api-keys` do */
    private function ofTheApiKeys(Reads $reads): array
    {
        $transaction = $this->databases->transaction;
        $prefix = ApiKeyPrefix::of($this->settings->apiKeyPrefix());

        return [
            CreateApiKey::class => new CreateApiKey(
                $transaction,
                $this->sessions->callers,
                $prefix,
                $this->needs->acceptsSignedRequests,
            ),
            ListApiKeys::class => new ListApiKeys($reads),
            RevokeApiKey::class => new RevokeApiKey($transaction),
            RevokeApiKeys::class => new RevokeApiKeys(new ApiKeys($transaction)),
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

    /** @return array<class-string, object> */
    private function webhooks(): array
    {
        return [Webhooks::class => new Webhooks($this->databases->transaction, $this->sendingKeys())];
    }

    /** @return array<class-string, object> what sends webhooks */
    private function sending(): array
    {
        return [
            SendWebhook::class => new SendWebhook(
                $this->sendingKeys(),
                $this->databases->transaction,
                $this->databases->outbox(),
            ),
        ];
    }

    private function sendingKeys(): SendingKeys
    {
        return SendingKeys::of($this->settings->webhookSendingKey());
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
