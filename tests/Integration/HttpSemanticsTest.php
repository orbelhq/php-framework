<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use ArrayObject;
use Nyholm\Psr7\Response;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Http\Input;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class HttpSemanticsTest extends TestCase
{
    private TestClient $client;

    protected function setUp(): void
    {
        /** @var ArrayObject<string, string> $note */
        $note = new ArrayObject(['text' => 'first']);
        $app = new Application(new Container(), new Router(), new VersionPolicy());
        $app->routes(static function (Router $router) use ($note): void {
            $router->version(1, static function (Router $router) use ($note): void {
                $router->get('/note', static fn(): array => ['text' => $note['text']]);
                $router->put('/note', static function (Input $input) use ($note): array {
                    $note['text'] = $input->string('text');

                    return ['text' => $note['text']];
                })->rules(['text' => 'required|string']);
                $router->delete('/draft', static fn(): null => null);
                $router->get('/large', static fn(): array => ['text' => str_repeat('orbel ', 400)]);
                $router->get('/own', static fn(): ResponseInterface => new Response(
                    200,
                    ['Content-Type' => 'application/json', 'ETag' => '"v7"', 'Cache-Control' => 'max-age=60'],
                    '{}',
                ));
            });
        });
        $this->client = new TestClient($app);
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
        self::assertSame('', $this->gzip('gzip;q=0')->header('Content-Encoding'));
        self::assertSame('', $this->gzip('*, gzip;q=0')->header('Content-Encoding'));
        self::assertSame('gzip', $this->gzip('*')->header('Content-Encoding'));
        self::assertSame(304, $this->gzip('gzip', $plain->header('ETag'))->status());
        self::assertSame('', $this->client->get('/v1/note', ['Accept-Encoding' => 'gzip'])->header('Content-Encoding'));
    }

    public function testIfMatchLetsAWriteThroughOnlyOnTheCurrentRepresentation(): void
    {
        $tag = $this->client->get('/v1/note')->header('ETag');
        $first = $this->put(['If-Match' => $tag]);
        $stale = $this->put(['If-Match' => $tag]);

        self::assertSame(200, $first->status());
        self::assertSame(412, $stale->status());
        self::assertSame('Precondition Failed', $stale->json()['title'] ?? null);
        $changed = 'If-Match does not match the current resource: read it again, then send its new ETag in If-Match.';
        self::assertSame($changed, $stale->json()['detail'] ?? null);
        self::assertSame(['data' => ['text' => 'second']], $this->client->get('/v1/note')->json());
        self::assertSame(200, $this->put(['If-Match' => '*'])->status());
        self::assertSame(200, $this->put()->status());
        $missing = $this->client->delete('/v1/draft', ['If-Match' => '*']);

        self::assertSame(412, $missing->status());
        // The same answer whether the resource changed or does not exist.
        self::assertSame($changed, $missing->json()['detail'] ?? null);
    }

    /**
     * @param array<string, string> $headers
     */
    private function put(array $headers = []): TestResponse
    {
        return $this->client->request('PUT', '/v1/note', ['text' => 'second'], $headers);
    }

    #[RunInSeparateProcess]
    public function testABodyThatZlibCannotCompressIsSentAsIs(): void
    {
        require dirname(__DIR__) . '/Fixtures/Overrides/zlib.php';

        $response = $this->client->get('/v1/large', ['Accept-Encoding' => 'gzip']);

        self::assertSame(200, $response->status());
        self::assertSame('', $response->header('Content-Encoding'));
        self::assertSame(['data' => ['text' => str_repeat('orbel ', 400)]], $response->json());
    }

    private function gzip(string $acceptEncoding, string $ifNoneMatch = ''): TestResponse
    {
        $headers = ['Accept-Encoding' => $acceptEncoding, 'If-None-Match' => $ifNoneMatch];

        return $this->client->get('/v1/large', array_filter($headers, static fn(string $value): bool => $value !== ''));
    }
}
