<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Body;

use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Body\LargeBodies;
use Orbel\Security\Limits\ConcurrencyLimitReached;
use Orbel\Tests\Http\Server\LargeRequests;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Http\Server\WebhookSite;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LargeBodiesTest extends TestCase
{
    private const int USUAL = 65_536;

    public function testServesEightLargeBodiesAtOnce(): void
    {
        self::assertSame(200, LargeRequests::atOnce(8, self::USUAL + 1)->status);
    }

    public function testRefusesOneMoreAfterThreeSeconds(): void
    {
        $site = new Site(static fn(): mixed => require __DIR__ . '/../../../Routing/Library/BookRoutes.php');
        $body = '{"title":"' . str_repeat('a', self::USUAL) . '"}';
        $start = hrtime(true);

        $response = LargeRequests::atOnce(8, self::USUAL + 1, static fn(): OutgoingResponse
            => $site->call('POST /v1/books', $body));

        self::assertSame([503, '1'], [$response->status, $response->headers['Retry-After'] ?? '']);
        self::assertEqualsWithDelta(3, (hrtime(true) - $start) / 1e9, 0.5);
    }

    #[TestWith(['203.0.113.7', 503], 'the same caller')]
    #[TestWith(['203.0.113.8', 422], 'another caller, whose title is too long')]
    public function testKeepsFourPlacesForTheOtherCallers(string $ip, int $status): void
    {
        $site = new Site(static fn(): mixed => require __DIR__ . '/../../../Routing/Library/BookRoutes.php')->from($ip);
        $body = '{"title":"' . str_repeat('a', self::USUAL) . '"}';

        $response = LargeRequests::duringTheOnesOf('ip:203.0.113.7', static fn(): OutgoingResponse
            => $site->call('POST /v1/books', $body));

        self::assertSame($status, $response->status);
    }

    #[TestWith(['203.0.113.7', 503], 'the same service')]
    #[TestWith(['203.0.113.8', 401], 'another service')]
    public function testKeepsFourPlacesForTheOtherServices(string $ip, int $status): void
    {
        $webhooks = WebhookSite::inMemory()->site->from($ip);

        $response = LargeRequests::duringTheOnesOf('ip:203.0.113.7', static fn(): OutgoingResponse
            => $webhooks->call('POST /v1/webhooks/crates', str_repeat('a', self::USUAL + 1)));

        self::assertSame($status, $response->status);
    }

    public function testServesABodyOfManyObjectsBesideTheOthers(): void
    {
        $objects = static fn(): OutgoingResponse => LargeRequests::withBody(self::many('{"a":1},'), 1);

        self::assertSame(200, LargeRequests::atOnce(7, self::USUAL + 1, $objects)->status);
    }

    #[TestWith(['{"a":1},'], 'objects')]
    #[TestWith(['[1],'], 'lists')]
    #[TestWith(['"a":1,'], 'keys')]
    #[TestWith(['"ab",'], 'short texts')]
    public function testServesOneBodyOfManyPiecesAtATime(string $piece): void
    {
        $this->expectException(ConcurrencyLimitReached::class);

        LargeRequests::withBody(self::many($piece), 2);
    }

    public function testDoesNotKeepTheTextDuringTheWork(): void
    {
        $request = new Request('POST', '/v1/books', [], IncomingBody::of(str_repeat('a', 4_000_000)));
        $before = memory_get_usage();

        $during = new LargeBodies('user:ann')->run($request, 5_000_000, memory_get_usage(...));

        self::assertLessThan($before + 1_000_000, $during);
    }

    public function testNeverHoldsTheWholeTextBeforeItsTurn(): void
    {
        $request = new Request('POST', '/v1/books', [], IncomingBody::of(str_repeat('a', 20_000_000)));
        memory_reset_peak_usage();
        $before = memory_get_usage();

        new LargeBodies('user:ann')->run($request, 20_000_000, static fn(): null => null);

        // The played body of the test takes its own 20 MB once.
        self::assertLessThan($before + 21_000_000, memory_get_peak_usage());
    }

    public function testMakesALargeWebhookWaitBeforeItsSignatureIsChecked(): void
    {
        $webhooks = WebhookSite::inMemory();
        $body = str_repeat('a', self::USUAL + 1);

        $response = LargeRequests::atOnce(8, self::USUAL + 1, static fn(): OutgoingResponse
            => $webhooks->site->call('POST /v1/webhooks/crates', $body));

        self::assertSame(503, $response->status);
    }

    public function testKeepsThePlaceOfALargeWebhookDuringItsAction(): void
    {
        $body = '{"type":"crate.moved","data":{"note":"Up"},"others":"' . str_repeat('a', self::USUAL) . '"}';

        self::assertSame(503, WebhookSite::inMemory()->send($body)->status);
    }

    public function testNeverCountsAUsualBody(): void
    {
        self::assertSame(200, LargeRequests::atOnce(20, self::USUAL)->status);
    }

    public function testRefusesABodyThatIsTooLargeBeforeItWaits(): void
    {
        try {
            LargeRequests::atOnce(1, LargeRequests::LARGEST + 1);
            self::fail('It is served.');
        } catch (Problem $refusal) {
            self::assertSame('too_large', $refusal->errorCode);
        }
    }

    private static function many(string $piece): string
    {
        return str_repeat($piece, intdiv(LargeRequests::LARGEST, strlen($piece)) - 1);
    }
}
