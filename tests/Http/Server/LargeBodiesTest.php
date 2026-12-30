<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Closure;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\LargeBodies;
use PHPUnit\Framework\TestCase;

final class LargeBodiesTest extends TestCase
{
    private const int USUAL = 65_536;

    private const int LARGEST = 100_000;

    public function testServesEightLargeBodiesAtOnce(): void
    {
        self::assertSame(200, self::serveInside(8, self::USUAL + 1)->status);
    }

    public function testRefusesOneMoreAfterThreeSeconds(): void
    {
        $site = new Site(static fn(): mixed => require __DIR__ . '/../../Routing/Library/BookRoutes.php');
        $body = '{"title":"' . str_repeat('a', self::USUAL) . '"}';
        $start = hrtime(true);

        $response = self::serveInside(8, self::USUAL + 1, static fn(): OutgoingResponse
            => $site->call('POST /v1/books', $body)->response);

        self::assertSame([503, '1'], [$response->status, $response->headers['Retry-After'] ?? '']);
        self::assertEqualsWithDelta(3, (hrtime(true) - $start) / 1e9, 0.5);
    }

    public function testNeverCountsAUsualBody(): void
    {
        self::assertSame(200, self::serveInside(20, self::USUAL)->status);
    }

    public function testRefusesABodyThatIsTooLargeBeforeItWaits(): void
    {
        try {
            self::serveInside(1, self::LARGEST + 1);
            self::fail('It is served.');
        } catch (Problem $refusal) {
            self::assertSame('too_large', $refusal->errorCode);
        }
    }

    /**
     * Each request is served during the one before.
     *
     * @param ?Closure(): OutgoingResponse $last
     */
    private static function serveInside(int $requests, int $bytes, ?Closure $last = null): OutgoingResponse
    {
        $body = str_repeat('a', $bytes);
        $request = new Request('POST', '/v1/books', [], static fn(int $most): string => substr($body, 0, $most));
        $serve = $last ?? static fn(): OutgoingResponse => new OutgoingResponse(200);

        for ($left = $requests; $left > 0; --$left) {
            $serve = self::serving($request, $serve);
        }

        return $serve();
    }

    /**
     * @param Closure(): OutgoingResponse $work
     * @return Closure(): OutgoingResponse
     */
    private static function serving(Request $request, Closure $work): Closure
    {
        return static fn(): OutgoingResponse => LargeBodies::atOnce()->run($request, self::LARGEST, $work);
    }
}
