<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\Greeting;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class HttpSemanticsTest extends TestCase
{
    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = new TestClient(Api::with()->version(1, [
            Route::get('/note', static fn(): Greeting => Greeting::saying('first')),
            Route::get('/large', self::large(...)),
            Route::get('/own', self::own(...)),
        ]));
    }

    public function testEveryResponseHasTheDefaultHeaders(): void
    {
        $response = $this->client->get('/v1/note');

        self::assertSame('no-cache', $response->header('Cache-Control'));
        self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
        self::assertSame("default-src 'none'; frame-ancestors 'none'", $response->header('Content-Security-Policy'));
        self::assertSame('no-referrer', $response->header('Referrer-Policy'));
        self::assertSame('Accept-Encoding', $response->header('Vary'));
        $this->client->get('/note', ['Accept-Version' => '1'])->assertHeader('Vary', 'Accept-Version, Accept-Encoding');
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
        $head = new ServerRequest('HEAD', '/v1/note', ['If-None-Match' => '*']);

        $this->client->get('/v1/note', ['If-None-Match' => '"other"'])->assertOk();
        $this->client->send($head)->assertStatus(304);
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

    private function gzip(string $acceptEncoding, string $ifNoneMatch = ''): TestResponse
    {
        $headers = ['Accept-Encoding' => $acceptEncoding, 'If-None-Match' => $ifNoneMatch];

        return $this->client->get('/v1/large', array_filter($headers, static fn(string $value): bool => $value !== ''));
    }

    private static function large(): Greeting
    {
        return Greeting::saying(str_repeat('orbel ', 400));
    }

    private static function own(): ResponseInterface
    {
        $headers = ['Content-Type' => 'application/json', 'ETag' => '"v7"', 'Cache-Control' => 'max-age=60'];

        return new Response(200, $headers, '{}');
    }
}
