<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use Orbel\Config\CoreSettings;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Server\ActionRunner;
use Orbel\Http\Server\App;
use Orbel\Http\Server\BusyServer;
use Orbel\Http\Server\Endpoints;
use Orbel\Http\Server\Middlewares;
use Orbel\Http\Server\Origins;
use Orbel\Http\Server\RateLimiter;
use Orbel\Http\Server\Readiness;
use Orbel\Observability\StartStep;
use Orbel\Observability\Steps;
use Orbel\Routing\Features;
use Orbel\Routing\FeatureState;
use Orbel\Routing\Router;
use Orbel\Security\CallerCheck;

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
        private Substitutes $substitutes,
    ) {}

    /** @param Closure(class-string): object $build */
    public function app(Closure $build, Steps $start): App
    {
        $endpoints = $this->endpoints($build);
        $start->enter(StartStep::Checks);

        return new App(
            $this->router(),
            $endpoints,
            new ActionRunner($this->databases->routeTransaction(), $this->stores->idempotency, $this->callTime),
            $this->readiness(),
            new CallerCheck($this->substitutes->clock, $this->substitutes->users ?? $this->sessions->stored),
            $this->rateLimiter(),
            Origins::of($this->settings->allowedOrigins()),
        );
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

    /** @param Closure(class-string): object $build */
    private function endpoints(Closure $build): Endpoints
    {
        $globalMiddlewares = Middlewares::of($this->needs->globalMiddlewares, $build);

        return new Endpoints($this->needs->routes, $build, $globalMiddlewares);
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
