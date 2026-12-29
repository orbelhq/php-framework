<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use Closure;
use Orbel\Http\Idempotency;
use Orbel\Http\Outcome;
use Orbel\Http\Readiness;
use Orbel\Http\Request;
use Orbel\Persistence\Migrations;
use Orbel\Routing\App;
use Orbel\Routing\Execution;
use Orbel\Routing\Features;
use Orbel\Routing\FeatureState;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\Router;
use Orbel\Tests\Persistence\TestDatabase;

final readonly class Site
{
    public MovingClock $clock;

    private App $app;

    private string $clientIp;

    /** @param Closure(): mixed $routes */
    public function __construct(Closure $routes, ?TestDatabase $database = null, ?FeatureState $untouched = null)
    {
        $base = $database ?? TestDatabase::empty('sqlite:');
        $this->clock = new MovingClock();
        $this->clientIp = '203.0.113.7';
        $this->app = new App(
            new Router(
                RouteCollector::in($routes, 'The test'),
                static fn(string $action): object => new $action($base->database),
                new Features($base->readSide, $untouched ?? FeatureState::off()),
            ),
            new Execution($base->transaction, $base->readSide, new Idempotency($base->transaction, $this->clock)),
            new Readiness($base->readSide, Migrations::of($base->connection, TestDatabase::folders())),
            $this->clock,
        );
    }

    public function from(string $clientIp): self
    {
        return clone($this, ['clientIp' => $clientIp]);
    }

    /** @param array<string, string> $headers the names are in lower case */
    public function call(string $request, string $body = '', array $headers = []): Outcome
    {
        return $this->app->handle(new Request(
            (string) strstr($request, ' ', before_needle: true),
            ltrim((string) strstr($request, ' ')),
            ['content-type' => 'application/json', ...$headers],
            static fn(int $most): string => substr($body, 0, $most),
            $this->clientIp,
        ));
    }
}
