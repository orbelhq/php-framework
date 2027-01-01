<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Config\CoreSettings;
use Orbel\Files\StoredFileReader;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Server\App;
use Orbel\Http\Server\CallerRecognition;
use Orbel\Http\Server\DirectAnswers;
use Orbel\Http\Server\Endpoint\ActionRunner;
use Orbel\Http\Server\Endpoint\EndpointBuilder;
use Orbel\Http\Server\Endpoint\Endpoints;
use Orbel\Http\Server\Exchange\Origins;
use Orbel\Http\Server\Limits\RateLimiter;
use Orbel\Http\Server\ProjectCallers;
use Orbel\Http\Server\Readiness;
use Orbel\Http\Webhooks\ReceivedWebhooks;
use Orbel\Observability\Metrics\StartStep;
use Orbel\Observability\Metrics\Steps;
use Orbel\Routing\Features\FeatureGuards;
use Orbel\Routing\Features\Features;
use Orbel\Routing\Features\FeatureState;
use Orbel\Routing\Matching\RouteTree;
use Orbel\Routing\Router;
use Orbel\Routing\RouteTransaction;
use Orbel\Security\ApiKeys\ApiKeyCallers;
use Orbel\Security\ApiKeys\SignedRequests;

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
        $features = $this->features($build);
        $builder = $this->builder($build, $runner, $transaction);
        $middlewares = $builder->middlewares($this->needs->globalMiddlewares);
        $endpoints = new Endpoints($this->needs->routes, $builder, $middlewares, $features);
        $start->enter(StartStep::Checks);

        return new App(
            new Router($this->addresses(), $features),
            $endpoints,
            $runner,
            new DirectAnswers($this->readiness(), $this->documentation(), $this->nextStep()),
            $this->callers($build),
            $this->rateLimiter(),
            Origins::of($this->settings->allowedOrigins()),
        );
    }

    /** @param Closure(class-string): object $build */
    private function callers(Closure $build): CallerRecognition
    {
        return new CallerRecognition(
            $this->sessions->callers,
            $this->apiKeys(),
            $this->signedRequests(),
            ProjectCallers::of($this->needs->ownCallers, $build),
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
        $document = ProjectDocument::of($this->needs->routes, $this->settings, $this->stores->idempotency !== null);

        return $this->settings->documentation->isPublic() ? $document : null;
    }

    /** @return ?string null when a route answers, or when the project is not on the machine of its author (L23) */
    private function nextStep(): ?string
    {
        return $this->needs->routes === [] && $this->settings->isLocal()
            ? 'This project has no address yet. Create its first domain: orbel make domain Invoice'
            : null;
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

    public function addresses(): RouteTree
    {
        return new RouteTree($this->needs->routes);
    }

    /** @param Closure(class-string): object $build */
    private function features(Closure $build): Features
    {
        $usualState = $this->settings->isLocal() ? FeatureState::on() : FeatureState::off();

        return new Features($this->databases->reads, $usualState, new FeatureGuards($this->needs->guards(), $build));
    }

    public function readiness(): Readiness
    {
        return new Readiness($this->databases->databaseCheck(), $this->sessions->chosenStore);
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
