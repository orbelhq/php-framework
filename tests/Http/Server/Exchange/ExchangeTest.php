<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Exchange;

use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Exchange\Exchange;
use Orbel\Http\Server\Exchange\Origins;
use Orbel\Http\Server\Exchange\RequestMetrics;
use Orbel\Http\Server\Exchange\RequestTrace;
use Orbel\Http\Server\Exchange\Sending;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\Steps;
use Orbel\Observability\Tracing\Tracer;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\TestCase;

final class ExchangeTest extends TestCase
{
    public function testSaysInTheLogsWhyATokenIsRefused(): void
    {
        $line = self::lineOf(Problem::notSignedIn('token_expired')->response(), self::sending());

        self::assertSame('unauthenticated', $line['error.type'] ?? null);
        self::assertSame('token_expired', $line['event.reason'] ?? null);
    }

    public function testInventsNoReason(): void
    {
        self::assertArrayNotHasKey('event.reason', self::lineOf(Problem::notSignedIn()->response(), self::sending()));
    }

    public function testKeepsTheStatusOfAnAnswerThatTheCallerDidNotWaitFor(): void
    {
        $cut = new Sending(static fn(): bool => true, static fn(): bool => false);
        ob_start();
        $cut->pieces(['a parcel']);
        ob_end_clean();

        $line = self::lineOf(new OutgoingResponse(200, 'a parcel'), $cut);

        self::assertSame('info', $line['level'] ?? null);
        self::assertSame(200, $line['http.response.status_code'] ?? null);
        self::assertSame('client_disconnected', $line['event.reason'] ?? null);
    }

    public function testTellsTheCallerNothingOfTheReason(): void
    {
        $refused = Problem::notSignedIn('token_expired')->response();
        $notSignedIn = Problem::notSignedIn()->response();

        self::assertSame([$notSignedIn->content, $notSignedIn->headers], [$refused->content, $refused->headers]);
    }

    private static function sending(): Sending
    {
        return new Sending(static fn(): bool => false, static fn(): bool => false);
    }

    /** @return array<mixed> */
    private static function lineOf(OutgoingResponse $response, Sending $sending): array
    {
        $logs = Reader::ofTheLogs();
        $request = new Request('GET', '/v1/orders', [], IncomingBody::of(''));
        $metrics = new RequestMetrics(Metrics::empty());
        $trace = RequestTrace::begin(new Tracer(), '');

        new Exchange($request, Steps::ofARequest(), true, Origins::of([]), $metrics, $trace, $sending)
            ->report($response);

        return $logs->lines()[0] ?? [];
    }
}
