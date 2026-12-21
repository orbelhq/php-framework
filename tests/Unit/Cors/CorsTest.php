<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cors;

use Orbel\Container\Container;
use Orbel\Cors\Cors;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use PHPUnit\Framework\TestCase;

final class CorsTest extends TestCase
{
    public function testPreflightRequestsAreAnsweredWithoutReachingTheRoute(): void
    {
        $response = $this->client(new Cors(['https://app.example.com']))->request('OPTIONS', '/v1/users', headers: [
            'Origin' => 'https://app.example.com',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Authorization, Content-Type',
        ]);

        self::assertSame(204, $response->status());
        self::assertSame('https://app.example.com', $response->header('Access-Control-Allow-Origin'));
        self::assertSame('POST', $response->header('Access-Control-Allow-Methods'));
        self::assertSame('Authorization, Content-Type', $response->header('Access-Control-Allow-Headers'));
        self::assertSame('600', $response->header('Access-Control-Max-Age'));
        self::assertSame('Origin', $response->header('Vary'));
        self::assertSame('', $response->header('Access-Control-Allow-Credentials'));
    }

    public function testAPreflightIsCachedForTheMaxAgeOfACopy(): void
    {
        $cors = new Cors(['https://app.example.com']);
        $preflight = ['Origin' => 'https://app.example.com', 'Access-Control-Request-Method' => 'GET'];

        $longer = $this->client($cors->withMaxAge(3600))->request('OPTIONS', '/v1/users', headers: $preflight);
        $default = $this->client($cors)->request('OPTIONS', '/v1/users', headers: $preflight);

        self::assertSame('3600', $longer->header('Access-Control-Max-Age'));
        self::assertSame('600', $default->header('Access-Control-Max-Age'));
    }

    public function testTheListedOriginsMaySendTheSessionCookieWhenAsked(): void
    {
        $client = $this->client(new Cors(['https://app.example.com'], credentials: true));
        $origin = ['Origin' => 'https://app.example.com'];
        $preflight = $client->request('OPTIONS', '/v1/users', headers: $origin + [
            'Access-Control-Request-Method' => 'PATCH',
        ]);

        self::assertSame('true', $client->get('/v1/users', $origin)->header('Access-Control-Allow-Credentials'));
        self::assertSame('true', $preflight->header('Access-Control-Allow-Credentials'));
    }

    public function testAnOriginOffTheListMayNotSendTheSessionCookie(): void
    {
        $client = $this->client(new Cors(['https://app.example.com'], credentials: true));
        $other = $client->get('/v1/users', ['Origin' => 'https://evil.test']);

        self::assertSame('', $other->header('Access-Control-Allow-Credentials'));
    }

    public function testAnyOriginMayNotSendTheSessionCookie(): void
    {
        $any = $this->client(new Cors(credentials: true))->get('/v1/users', ['Origin' => 'https://app.example.com']);

        self::assertSame('*', $any->header('Access-Control-Allow-Origin'));
        self::assertSame('', $any->header('Access-Control-Allow-Credentials'));
    }

    public function testAnOptionsRequestThatAsksForNoMethodIsNoPreflight(): void
    {
        $response = $this->client(new Cors(['https://app.example.com']))->request('OPTIONS', '/v1/users', headers: [
            'Origin' => 'https://app.example.com',
        ]);

        self::assertSame('', $response->header('Access-Control-Max-Age'));
    }

    public function testARequestThatIsNoOptionsIsNoPreflight(): void
    {
        $response = $this->client(new Cors(['https://app.example.com']))->get('/v1/users', [
            'Origin' => 'https://app.example.com',
            'Access-Control-Request-Method' => 'POST',
        ]);

        self::assertSame(200, $response->status());
        self::assertSame('', $response->header('Access-Control-Max-Age'));
    }

    public function testResponsesAndErrorsCarryTheOrigin(): void
    {
        $client = $this->client(new Cors());

        self::assertSame(
            '*',
            $client->get('/v1/users', ['Origin' => 'https://a.test'])->header('Access-Control-Allow-Origin'),
        );
        self::assertSame(
            '*',
            $client->get('/v1/missing', ['Origin' => 'https://a.test'])->header('Access-Control-Allow-Origin'),
        );
    }

    public function testOtherOriginsGetNoCorsHeaders(): void
    {
        $response = $this->client(new Cors(['https://app.example.com']))->get(
            '/v1/users',
            ['Origin' => 'https://evil.test'],
        );

        self::assertSame(200, $response->status());
        self::assertSame('', $response->header('Access-Control-Allow-Origin'));
    }

    public function testAnAnswerToAnotherOriginStillVariesOnTheOrigin(): void
    {
        $client = $this->client(new Cors(['https://app.example.com']));

        self::assertSame('Origin', $client->get('/v1/users', ['Origin' => 'https://evil.test'])->header('Vary'));
        self::assertSame('Origin', $client->get('/v1/users')->header('Vary'));
    }

    private function client(Cors $cors): TestClient
    {
        $app = new Application(new Container());
        $app->routes(self::versions(...));
        $app->middleware($cors);

        return new TestClient($app);
    }

    private static function versions(Router $router): void
    {
        $router->version(1, self::routes(...));
    }

    private static function routes(Router $router): void
    {
        $router->get('/users', static fn(): array => []);
    }
}
