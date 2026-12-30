<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Closure;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\ActionRunner;
use Orbel\Http\Server\App;
use Orbel\Http\Server\Endpoints;
use Orbel\Http\Server\Idempotency;
use Orbel\Http\Server\Middlewares;
use Orbel\Http\Server\Origins;
use Orbel\Http\Server\Outcome;
use Orbel\Http\Server\RateLimiter;
use Orbel\Http\Server\Readiness;
use Orbel\Observability\RequestStep;
use Orbel\Observability\Steps;
use Orbel\Persistence\DatabaseCheck;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Routing\Features;
use Orbel\Routing\FeatureState;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\Router;
use Orbel\Routing\RouteTransaction;
use Orbel\Security\CallerCheck;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;

final readonly class Site
{
    public MovingClock $clock;

    private App $app;

    private string $clientIp;

    /** @param Closure(): mixed $routes */
    public function __construct(
        Closure $routes,
        ?TestDatabase $database = null,
        ?FeatureState $untouched = null,
        int $requestsPerMinute = 1_000_000,
    ) {
        $base = $database ?? TestDatabase::empty('sqlite:');
        $this->clock = new MovingClock();
        $this->clientIp = '203.0.113.7';
        $migrations = Migrations::of($base->connection, TestDatabase::folder());
        $all = RouteCollector::in($routes, 'The test')->routes;
        $build = static fn(string $class): object => new $class($base->database);
        $this->app = new App(
            new Router($all, new Features($base->readSide, $untouched ?? FeatureState::off())),
            new Endpoints($all, $build, Middlewares::of([], $build)),
            new ActionRunner(
                new RouteTransaction($base->transaction, $base->readSide),
                new Idempotency($base->transaction, $this->clock),
                new CallTime(),
            ),
            new Readiness($base->readSide, $migrations, new DatabaseCheck($base->connection, $migrations)),
            new CallerCheck($this->clock, null),
            RateLimiter::inDatabase($base->transaction, $requestsPerMinute, 12),
            Origins::of(['https://shop.example.com']),
        );
    }

    public function from(string $clientIp): self
    {
        return clone($this, ['clientIp' => $clientIp]);
    }

    /** @param array<string, string> $headers the names are in lower case */
    public function call(string $request, string $body = '', array $headers = []): Outcome
    {
        return $this->app->handle($this->request($request, $body, $headers), Steps::ofARequest());
    }

    /** @return array<string, float> how many times this request went through each step, in order */
    public function steps(string $request, string $body = ''): array
    {
        $now = 0;
        $steps = new Steps(RequestStep::Route, static function () use (&$now): int {
            return $now += 1_000_000;
        });
        $this->app->handle($this->request($request, $body, []), $steps);
        $steps->record();

        return $steps->fields();
    }

    /** @param array<string, string> $headers */
    private function request(string $request, string $body, array $headers): Request
    {
        return new Request(
            (string) strstr($request, ' ', before_needle: true),
            ltrim((string) strstr($request, ' ')),
            ['content-type' => 'application/json', ...$headers],
            static fn(int $most): string => substr($body, 0, $most),
            $this->clientIp,
        );
    }
}
