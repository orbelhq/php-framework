<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\RecordPaths;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;

/**
 * `maxBody()` of a route whose handler reads the request itself, such as a webhook.
 */
final class BodyLimitTest extends TestCase
{
    private const string REFUSED = 'The request body is larger than 1000 bytes.';

    public function testABodyThatFitsReachesTheHandlerWhole(): void
    {
        foreach ([Stream::create(self::body(1000)), self::arriving(self::body(1000))] as $body) {
            self::client()->send(self::request($body))->assertOk()->assertJsonPath('data', [self::body(1000)]);
        }
    }

    public function testALargerBodyIsRefusedBeforeAnyCodeOfTheProject(): void
    {
        $guard = new RecordPaths();

        foreach ([Stream::create(self::body(5000)), self::arriving(self::body(5000))] as $body) {
            self::client($guard)->send(self::request($body))
                ->assertStatus(413)
                ->assertJsonPath('detail', self::REFUSED);
        }

        self::assertSame([], $guard->paths);
    }

    public function testTheSizeThatTheClientDeclaresIsEnough(): void
    {
        $request = self::request(self::arriving(''));

        self::client()->send($request->withHeader('Content-Length', '1000'))->assertOk();
        self::client()->send($request->withHeader('Content-Length', '1001'))->assertStatus(413);
    }

    public function testASizeDeclaredTooSmallHidesNothing(): void
    {
        $request = self::request(Stream::create(self::body(5000)))->withHeader('Content-Length', '10');

        self::client()->send($request)->assertStatus(413);
    }

    private static function body(int $size): string
    {
        return str_repeat('a', $size);
    }

    /**
     * A body that arrives from the network, and does not know its size.
     */
    private static function arriving(string $body): StreamInterface
    {
        $ends = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        self::assertIsArray($ends);
        fwrite($ends[0], $body);
        fclose($ends[0]);

        return Stream::create($ends[1]);
    }

    private static function request(StreamInterface $body): ServerRequestInterface
    {
        return new ServerRequest('POST', '/webhooks/pay')->withBody($body);
    }

    private static function client(RecordPaths $guard = new RecordPaths()): TestClient
    {
        $read = static fn(ServerRequestInterface $request): array => [(string) $request->getBody()];

        return new TestClient(Api::of([Route::post('/webhooks/pay', $read)->use($guard)->maxBody(1000)]));
    }
}
