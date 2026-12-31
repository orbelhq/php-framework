<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use Orbel\ApiKeys\ApiKeyCallers;
use Orbel\ApiKeys\SignedRequests;
use Orbel\Config\CoreSettings;
use Orbel\Files\StoredFileReader;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Server\ActionRunner;
use Orbel\Http\Server\App;
use Orbel\Http\Server\BusyServer;
use Orbel\Http\Server\CallerRecognition;
use Orbel\Http\Server\DirectAnswers;
use Orbel\Http\Server\EndpointBuilder;
use Orbel\Http\Server\Endpoints;
use Orbel\Http\Server\Origins;
use Orbel\Http\Server\ProjectCallers;
use Orbel\Http\Server\RateLimiter;
use Orbel\Http\Server\Readiness;
use Orbel\Observability\StartStep;
use Orbel\Observability\Steps;
use Orbel\OpenApi\Document;
use Orbel\OpenApi\Service;
use Orbel\Routing\Features;
use Orbel\Routing\FeatureState;
use Orbel\Routing\Router;
use Orbel\Routing\RouteTransaction;
use Orbel\Webhooks\ReceivedWebhooks;

/**
 * Answers the requests of a project.
 *
 * @internal
 */
final readonly class ProjectRequests
{
    public function __construct(
        private CoreSettings $settings,
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ProjectStores $stores,
        private ProjectSessions $sessions,
        private CallTime $callTime,
    ) {}

    /** @param Closure(class-string): object $build */
    public function app(Closure $build, Steps $start): App
    {
        $transaction = $this->databases->routeTransaction();
        $runner = $this->runner($transaction);
        $endpoints = $this->endpoints($this->builder($build, $runner, $transaction));
        $start->enter(StartStep::Checks);

        return new App(
            $this->router(),
            $endpoints,
            $runner,
            new DirectAnswers($this->readiness(), $this->documentation()),
            new CallerRecognition(
                $this->sessions->callers,
                $this->apiKeys(),
                $this->signedRequests(),
                ProjectCallers::of($this->needs->ownCallers, $build),
            ),
            $this->rateLimiter(),
            Origins::of($this->settings->allowedOrigins()),
        );
    }

    /** @param Closure(class-string): object $build */
    private function builder(Closure $build, ActionRunner $runner, RouteTransaction $transaction): EndpointBuilder
    {
        return new EndpointBuilder(
            $build,
            $this->settings->ofTheProject,
            $runner,
            $transaction,
            new ReceivedWebhooks($this->databases->transaction),
            $this->stores->actionFiles,
            new StoredFileReader($this->databases->reads, $this->stores->fileStore),
        );
    }

    /**
     * Written even when nobody reads it: a view that it cannot describe stops every start in the same way (E9).
     *
     * @return ?string null when the settings keep it closed
     */
    private function documentation(): ?string
    {
        $service = $this->settings->observation->service();
        $document = Document::of($this->needs->routes, new Service(
            $service->name,
            $service->version,
            $this->settings->requestsPerMinute(),
            $this->settings->signInsPerIp(),
            $this->stores->idempotency !== null,
        ));

        return $this->settings->documentation->isPublic() ? $document : null;
    }

    private function runner(RouteTransaction $transaction): ActionRunner
    {
        return new ActionRunner(
            $transaction,
            $this->stores->idempotency,
            $this->callTime,
            $this->stores->actionFiles,
        );
    }

    private function apiKeys(): ?ApiKeyCallers
    {
        return $this->needs->acceptsApiKeys
            ? new ApiKeyCallers($this->databases->reads, $this->databases->transaction)
            : null;
    }

    private function signedRequests(): ?SignedRequests
    {
        return $this->needs->acceptsSignedRequests
            ? new SignedRequests($this->databases->reads, $this->databases->transaction)
            : null;
    }

    public function busyServer(): BusyServer
    {
        return new BusyServer($this->router());
    }

    private function router(): Router
    {
        $usualState = $this->settings->isLocal() ? FeatureState::on() : FeatureState::off();

        return new Router($this->needs->routes, new Features($this->databases->reads, $usualState));
    }

    public function readiness(): Readiness
    {
        return new Readiness($this->databases->databaseCheck(), $this->sessions->chosenStore);
    }

    private function endpoints(EndpointBuilder $build): Endpoints
    {
        return new Endpoints($this->needs->routes, $build, $build->middlewares($this->needs->globalMiddlewares));
    }

    private function rateLimiter(): RateLimiter
    {
        return new RateLimiter(
            $this->stores->counters,
            $this->databases->transaction,
            $this->settings->requestsPerMinute(),
            $this->settings->signInsPerIp(),
        );
    }
}
