<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Exchange;

use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Exchange\RequestTrace;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Observability\Metrics\Steps;
use Orbel\Tests\Observability\SentTrace;
use Orbel\Tests\Observability\Traces;
use PHPUnit\Framework\TestCase;

final class RequestTraceTest extends TestCase
{
    private const string CALLER = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-00';

    public function testShowsTheRequestWithoutItsAddress(): void
    {
        $request = self::sentFor(new OutgoingResponse(200), '/v1/orders/{orderId}')->span('GET /v1/orders/{orderId}');

        self::assertSame([2, '00f067aa0ba902b7'], [$request->kind, $request->parent]);
        self::assertSame([
            'http.request.method' => 'GET',
            'http.route' => '/v1/orders/{orderId}',
            'http.response.status_code' => '200',
        ], $request->attributes);
        self::assertFalse($request->hasFailed);
    }

    public function testShowsItsStepsInside(): void
    {
        $sent = self::sentFor(new OutgoingResponse(200), '/v1/orders');

        self::assertSame(['GET /v1/orders', 'queue', 'route', 'action'], $sent->names());
        [$request, $queue] = [$sent->span('GET /v1/orders'), $sent->span('queue')];
        self::assertSame([$request->id, $request->id], [$queue->parent, $sent->span('action')->parent]);
        self::assertSame($request->time->start, $queue->time->start);
        self::assertSame($request->time->end, $sent->span('action')->time->end);
    }

    public function testShowsAFailureOfTheServerOnly(): void
    {
        $failure = self::sentFor(Problem::internal()->response(), '/v1/orders')->span('GET /v1/orders');
        $refusal = self::sentFor(new Problem(404, 'not_found', 'No.')->response(), '')->span('GET');

        self::assertSame([true, 'internal'], [$failure->hasFailed, $failure->attributes['error.type'] ?? '']);
        self::assertFalse($refusal->hasFailed);
    }

    public function testNamesAnUnknownMethodAsOpenTelemetryDoes(): void
    {
        $request = self::sentFor(new OutgoingResponse(405), '', 'PROPFIND')->span('HTTP');

        self::assertSame('_OTHER', $request->attributes['http.request.method'] ?? '');
    }

    public function testForgetsALookAtTheHealth(): void
    {
        $traces = Traces::ofNothingYet();

        RequestTrace::begin($traces->tracer, self::CALLER)->forget();

        self::assertNull($traces->tracer->child());
    }

    private static function sentFor(OutgoingResponse $response, string $route, string $method = 'GET'): SentTrace
    {
        $traces = Traces::ofNothingYet();
        $trace = RequestTrace::begin($traces->tracer, self::CALLER);
        $steps = Steps::ofARequest(waiting: 3_000_000);
        $steps->nameRoute($route);
        $steps->enter(RequestStep::Action);
        $steps->record();

        $trace->end(new Request($method, '/v1/orders/7', [], IncomingBody::of('')), $response, $steps);

        return $traces->sent();
    }
}
