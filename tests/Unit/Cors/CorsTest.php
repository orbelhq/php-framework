<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cors;

use Nyholm\Psr7\ServerRequest;
use Orbel\Cors\Cors;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use PHPUnit\Framework\TestCase;

final class CorsTest extends TestCase
{
    public function testPreflightRequestsAreAnsweredWithoutReachingTheRoute(): void
    {
        $response = $this->client(new Cors(['https://app.example.com']))->send(self::options([
            'Origin' => 'https://app.example.com',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Authorization, Content-Type',
        ]));

        self::assertSame(204, $response->status());
        self::assertSame('https://app.example.com', $response->header('Access-Control-Allow-Origin'));
        self::assertSame('POST', $response->header('Access-Control-Allow-Methods'));
        self::assertSame('Authorization, Content-Type', $response->header('Access-Control-Allow-Headers'));
        self::assertSame('600', $response->header('Access-Control-Max-Age'));
        self::assertSame('Origin', $response->header('Vary'));
        self::assertSame('', $response->header('Access-Control-Allow-Credentials'));
    }

    public function testAPreflightIsCachedForItsMaxAge(): void
    {
        $preflight = ['Origin' => 'https://app.example.com', 'Access-Control-Request-Method' => 'GET'];

        $longer = $this->client(new Cors(maxAge: 3600))->send(new ServerRequest('OPTIONS', '/v1/users', $preflight));
        $default = $this->client(new Cors())->send(new ServerRequest('OPTIONS', '/v1/users', $preflight));

        self::assertSame('3600', $longer->header('Access-Control-Max-Age'));
        self::assertSame('600', $default->header('Access-Control-Max-Age'));
    }

    public function testTheListedOriginsMaySendTheSessionCookieWhenAsked(): void
    {
        $client = $this->client(new Cors(['https://app.example.com'], credentials: true));
        $origin = ['Origin' => 'https://app.example.com'];
        $preflight = $client->send(new ServerRequest('OPTIONS', '/v1/users', $origin + [
            'Access-Control-Request-Method' => 'PATCH',
        ]));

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
        $response = $this->client(new Cors(['https://app.example.com']))->send(self::options([
            'Origin' => 'https://app.example.com',
        ]));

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

        $evil = $client->get('/v1/users', ['Origin' => 'https://evil.test']);
        self::assertSame('Origin, Accept-Encoding', $evil->header('Vary'));
        self::assertSame('Origin, Accept-Encoding', $client->get('/v1/users')->header('Vary'));
    }

    /**
     * @param array<string, string> $headers
     */
    private static function options(array $headers): ServerRequest
    {
        return new ServerRequest('OPTIONS', '/v1/users', $headers);
    }

    private function client(Cors $cors): TestClient
    {
        $app = Api::with()->use($cors)->version(1, [Route::get('/users', static fn(): array => [])]);

        return new TestClient($app);
    }
}
