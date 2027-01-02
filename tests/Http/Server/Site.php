<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Closure;
use Orbel\Config\Settings;
use Orbel\Files\StoredFileReader;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Admission;
use Orbel\Http\Server\App;
use Orbel\Http\Server\CallerRecognition;
use Orbel\Http\Server\DirectAnswers;
use Orbel\Http\Server\Endpoint\ActionRunner;
use Orbel\Http\Server\Endpoint\EndpointBuilder;
use Orbel\Http\Server\Endpoint\Endpoints;
use Orbel\Http\Server\Endpoint\RouteTime;
use Orbel\Http\Server\Exchange\Origins;
use Orbel\Http\Server\Idempotency\Idempotency;
use Orbel\Http\Server\Idempotency\RedisIdempotency;
use Orbel\Http\Server\Idempotency\SqlIdempotency;
use Orbel\Http\Server\Limits\RateLimiter;
use Orbel\Http\Server\ProjectCallers;
use Orbel\Http\Server\Readiness;
use Orbel\Http\Webhooks\ReceivedWebhooks;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Observability\Metrics\Steps;
use Orbel\Redis\RedisClient;
use Orbel\Routing\Features\Features;
use Orbel\Routing\Features\FeatureState;
use Orbel\Routing\Matching\RouteTree;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\Router;
use Orbel\Routing\RouteTransaction;
use Orbel\Security\CallerCheck;
use Orbel\Security\Limits\Counters;
use Orbel\Security\Session\SignedInUsers;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Features\AnnOnly;
use Orbel\Tests\Routing\Features\Guards;

final readonly class Site
{
    public MovingClock $clock;

    private App $app;

    private string $clientIp;

    /**
     * @param Closure(): mixed $routes
     * @param array<string, string> $settings the ones of the project
     */
    public function __construct(
        Closure $routes,
        ?TestDatabase $database = null,
        ?FeatureState $untouched = null,
        int $requestsPerMinute = 1_000_000,
        ?RedisClient $redis = null,
        array $settings = [],
        ?SignedInUsers $users = null,
    ) {
        $base = $database ?? TestDatabase::empty('sqlite:');
        $this->clock = new MovingClock();
        $this->clientIp = '203.0.113.7';
        $all = RouteCollector::in($routes, 'The test')->routes;
        $idempotency = $this->idempotency($base, $redis);
        $time = new RouteTime(new CallTime());
        $runner = new ActionRunner(self::transaction($base), $idempotency, $time, $base->actionFiles);
        $endpoints = self::endpoints($base, $runner, new Settings($settings));
        $features = new Features($base->readSide, $untouched ?? FeatureState::off(), Guards::of(AnnOnly::class));
        $router = new Router(new RouteTree($all), $features);
        $answers = new Endpoints($all, $endpoints, $endpoints->middlewares([]), $features);
        $this->app = new App(
            $router,
            $answers,
            $runner,
            new DirectAnswers(new Readiness($base->check(), null), null, null),
            new Admission($this->callers($users), self::limits($base, $requestsPerMinute), $answers),
            Origins::of(['https://shop.example.com']),
            null,
        );
    }

    private function idempotency(TestDatabase $base, ?RedisClient $redis): Idempotency
    {
        return $redis === null
            ? new SqlIdempotency($base->transaction, $this->clock)
            : new RedisIdempotency($redis);
    }

    private function callers(?SignedInUsers $users): CallerRecognition
    {
        return new CallerRecognition(new CallerCheck($this->clock, $users), null, null, new ProjectCallers([]));
    }

    private static function endpoints(TestDatabase $base, ActionRunner $runner, Settings $settings): EndpointBuilder
    {
        return new EndpointBuilder(
            static fn(string $class): object => new $class($base->database),
            $settings,
            $runner,
            self::transaction($base),
            new ReceivedWebhooks($base->transaction),
            $base->actionFiles,
            new StoredFileReader($base->readSide, $base->fileStore),
        );
    }

    private static function transaction(TestDatabase $base): RouteTransaction
    {
        return new RouteTransaction($base->transaction, $base->readSide);
    }

    private static function limits(TestDatabase $base, int $requestsPerMinute): RateLimiter
    {
        $counters = Counters::inDatabase($base->transaction);

        return new RateLimiter($counters, $base->transaction, $requestsPerMinute, signInsPerIp: 12);
    }

    public function from(string $clientIp): self
    {
        return clone($this, ['clientIp' => $clientIp]);
    }

    /** @param array<string, string> $headers the names are in lower case */
    public function call(string $request, string $body = '', array $headers = []): OutgoingResponse
    {
        return $this->app->handle($this->request($request, $body, $headers), Steps::ofARequest());
    }

    /** What the logs and the metrics call this address. */
    public function route(string $request): string
    {
        $steps = Steps::ofARequest();
        $this->app->handle($this->request($request, '', []), $steps);

        return $steps->route;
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
            IncomingBody::of($body),
            $this->clientIp,
        );
    }
}
