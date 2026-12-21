<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Closure;
use Nyholm\Psr7\Response;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\Note;
use Orbel\Tests\Fixtures\Refuse;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class HttpSemanticsTest extends TestCase
{
    private const string CHANGED = 'If-Match does not match the current resource: read it again, '
        . 'then send its new ETag in If-Match.';

    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $v1 = self::v1(new Note());
        $app->routes(static fn(Router $router) => $router->version(1, $v1));
        $this->client = new TestClient($app);
    }

    /**
     * @return Closure(Router): void
     */
    private static function v1(Note $note): Closure
    {
        return static function (Router $router) use ($note): void {
            $router->get('/note', $note->show(...));
            $router->put('/note', $note->change(...))->rules(['text' => 'required|string']);
            $router->delete('/draft', static fn(): null => null);
            self::guardedRoutes($router);
            self::responseRoutes($router);
        };
    }

    public function testEveryResponseHasTheDefaultHeaders(): void
    {
        $response = $this->client->get('/v1/note');

        self::assertSame('no-cache', $response->header('Cache-Control'));
        self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
        self::assertSame("default-src 'none'; frame-ancestors 'none'", $response->header('Content-Security-Policy'));
        self::assertSame('no-referrer', $response->header('Referrer-Policy'));
        self::assertSame('', $response->header('Vary'));
        self::assertSame('Accept-Version', $this->client->get('/note', ['Accept-Version' => '1'])->header('Vary'));
    }

    public function testAMatchingIfNoneMatchAnswers304WithoutABody(): void
    {
        $tag = $this->client->get('/v1/note')->header('ETag');
        $response = $this->client->get('/v1/note', ['If-None-Match' => 'W/"other", ' . $tag]);

        self::assertMatchesRegularExpression('/^"[A-Za-z0-9_-]{22}"$/', $tag);
        self::assertSame(304, $response->status());
        self::assertSame($tag, $response->header('ETag'));
        self::assertSame('', (string) $response->response->getBody());
        self::assertSame('', $response->header('Content-Type'));
    }

    public function testAnotherTagIsA200AndTheWildcardA304(): void
    {
        self::assertSame(200, $this->client->get('/v1/note', ['If-None-Match' => '"other"'])->status());
        self::assertSame(304, $this->client->request('HEAD', '/v1/note', headers: ['If-None-Match' => '*'])->status());
    }

    public function testAResponseKeepsItsOwnETagAndCacheControl(): void
    {
        $response = $this->client->get('/v1/own', ['If-None-Match' => '"v7"']);

        self::assertSame(304, $response->status());
        self::assertSame('"v7"', $response->header('ETag'));
        self::assertSame('max-age=60', $response->header('Cache-Control'));
    }

    public function testALargeBodyIsGzippedWhenTheClientAcceptsIt(): void
    {
        $plain = $this->client->get('/v1/large');
        $gzip = $this->client->get('/v1/large', ['Accept-Encoding' => 'br, gzip;q=0.8']);

        self::assertSame('', $plain->header('Content-Encoding'));
        self::assertSame('Accept-Encoding', $plain->header('Vary'));
        self::assertSame('gzip', $gzip->header('Content-Encoding'));
        self::assertSame('Accept-Encoding', $gzip->header('Vary'));
        self::assertSame((string) $plain->response->getBody(), gzdecode((string) $gzip->response->getBody()));
        self::assertSame(substr($plain->header('ETag'), 0, -1) . '-gzip"', $gzip->header('ETag'));
    }

    public function testTheGzipFollowsTheWeightsOfTheClient(): void
    {
        $tag = $this->client->get('/v1/large')->header('ETag');

        self::assertSame('', $this->gzip('gzip;q=0')->header('Content-Encoding'));
        self::assertSame('', $this->gzip('*, gzip;q=0')->header('Content-Encoding'));
        self::assertSame('gzip', $this->gzip('*')->header('Content-Encoding'));
        self::assertSame(304, $this->gzip('gzip', $tag)->status());
        self::assertSame('', $this->client->get('/v1/note', ['Accept-Encoding' => 'gzip'])->header('Content-Encoding'));
    }

    #[TestWith(['GZIP', 'gzip'])]
    #[TestWith(['x-gzip, *;q=0', 'gzip'])]
    #[TestWith(['1gzip', ''])]
    public function testTheCodingIsReadInAnyCaseAndBeforeTheWildcard(string $acceptEncoding, string $encoding): void
    {
        self::assertSame($encoding, $this->gzip($acceptEncoding)->header('Content-Encoding'));
    }

    public function testIfMatchLetsAWriteThroughOnlyOnTheCurrentRepresentation(): void
    {
        $tag = $this->client->get('/v1/note')->header('ETag');
        $first = $this->put(['If-Match' => $tag]);
        $stale = $this->put(['If-Match' => $tag]);

        self::assertSame([200, 412], [$first->status(), $stale->status()]);
        self::assertSame(
            ['Precondition Failed', self::CHANGED],
            [$stale->json()['title'] ?? null, $stale->json()['detail'] ?? null],
        );
        self::assertSame(['data' => ['text' => 'second']], $this->client->get('/v1/note')->json());
    }

    public function testAWriteWithTheWildcardOrWithoutIfMatchGoesThrough(): void
    {
        self::assertSame(200, $this->put(['If-Match' => '*'])->status());
        self::assertSame(200, $this->put()->status());
    }

    public function testIfMatchOnAMissingResourceAnswersAsOnAChangedOne(): void
    {
        $missing = $this->client->delete('/v1/draft', ['If-Match' => '*']);

        self::assertSame([412, self::CHANGED], [$missing->status(), $missing->json()['detail'] ?? null]);
    }

    public function testIfMatchReadsTheGetRouteAsAGetRequestWould(): void
    {
        $secret = $this->client->request('PUT', '/v1/secret', ['text' => 'x'], ['If-Match' => '*']);
        $search = $this->client->delete('/v1/search', ['If-Match' => '*']);

        // The GET route keeps its content from this client: If-Match answers its 401, never its ETag.
        self::assertSame([401, 'Bearer'], [$secret->status(), $secret->header('WWW-Authenticate')]);
        self::assertSame(422, $search->status());
        self::assertSame(403, $this->client->delete('/v1/locked', ['If-Match' => '*'])->status());
        self::assertSame(412, $this->client->delete('/v1/search?q=orbel', ['If-Match' => '"other"'])->status());
    }

    public function testIfNoneMatchOnAWriteAnswers412WhenTheResourceMatches(): void
    {
        $tag = $this->client->get('/v1/note')->header('ETag');

        foreach (['*', $tag, 'W/' . $tag, '"other", ' . $tag] as $header) {
            $refused = $this->put(['If-None-Match' => $header]);

            self::assertSame(412, $refused->status());
            self::assertSame(
                'If-None-Match matches the current resource: it was not changed.',
                $refused->json()['detail'] ?? null,
            );
        }

        self::assertSame(200, $this->put(['If-None-Match' => '"other"'])->status());
        self::assertSame(
            $this->client->delete('/v1/draft')->status(),
            $this->client->delete('/v1/draft', ['If-None-Match' => '*'])->status(),
        );
    }

    /**
     * @param array<string, string> $headers
     */
    private function put(array $headers = []): TestResponse
    {
        return $this->client->request('PUT', '/v1/note', ['text' => 'second'], $headers);
    }

    private function gzip(string $acceptEncoding, string $ifNoneMatch = ''): TestResponse
    {
        $headers = ['Accept-Encoding' => $acceptEncoding, 'If-None-Match' => $ifNoneMatch];

        return $this->client->get('/v1/large', array_filter($headers, static fn(string $value): bool => $value !== ''));
    }

    /**
     * Routes for the error answers: a guard refuses /secret and /locked, and /search requires its query.
     */
    private static function guardedRoutes(Router $router): void
    {
        $router->get('/secret', static fn(): array => ['text' => 'hidden'])->middleware(new Refuse(401));
        $router->put('/secret', static fn(): array => ['text' => 'changed']);
        $router->get('/locked', static fn(): array => [])->middleware(new Refuse(403));
        $router->delete('/locked', static fn(): null => null);
        $router->get('/search', static fn(): array => [])->rules(['q' => 'required|string']);
        $router->delete('/search', static fn(): null => null);
    }

    /**
     * Routes whose response is large, or built by the handler with its own headers.
     */
    private static function responseRoutes(Router $router): void
    {
        $router->get('/large', static fn(): array => ['text' => str_repeat('orbel ', 400)]);
        $router->get('/own', static fn(): ResponseInterface => new Response(
            200,
            ['Content-Type' => 'application/json', 'ETag' => '"v7"', 'Cache-Control' => 'max-age=60'],
            '{}',
        ));
    }
}
