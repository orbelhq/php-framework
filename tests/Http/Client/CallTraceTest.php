<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use LogicException;
use Orbel\Http\Client\CallTrace;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Observability\Tracing\Span;
use Orbel\Observability\Tracing\SpanKind;
use Orbel\Observability\Tracing\TraceContext;
use Orbel\Tests\Observability\SentSpan;
use Orbel\Tests\Observability\Traces;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CallTraceTest extends TestCase
{
    public function testShowsACallAndGivesItsSpanToTheService(): void
    {
        [$span, $received] = self::spanOf(Service::url('/orders?token=zebra'));

        self::assertSame([3, 'GET'], [$span->kind, $span->name]);
        self::assertSame([
            'http.request.method' => 'GET',
            'server.address' => '127.0.0.1',
            'server.port' => substr(Service::address(), 10),
            'http.response.status_code' => '200',
        ], $span->attributes);
        self::assertStringEndsWith("-{$span->id}-01", $received);
        self::assertFalse($span->hasFailed);
    }

    #[TestWith([404])]
    #[TestWith([500])]
    public function testShowsARefusalAsAFailure(int $status): void
    {
        [$span] = self::spanOf(Service::url("/status/{$status}"));

        self::assertTrue($span->hasFailed);
        self::assertSame((string) $status, $span->attributes['http.response.status_code'] ?? '');
        self::assertSame((string) $status, $span->attributes['error.type'] ?? '');
    }

    public function testShowsAServiceThatDoesNotAnswer(): void
    {
        [$span] = self::spanOf('http://' . Service::closed() . '/');

        self::assertTrue($span->hasFailed);
        self::assertSame(ServiceUnavailable::class, $span->attributes['error.type'] ?? '');
        self::assertArrayNotHasKey('http.response.status_code', $span->attributes);
    }

    public function testShowsACallThatWasInterrupted(): void
    {
        $traces = Traces::ofNothingYet();
        $request = TraceContext::from('');
        $traces->tracer->begin($request);

        try {
            new CallTrace($traces->tracer)->around('a.example:443', 'GET', static fn() => throw new LogicException());
        } catch (LogicException) {
            $traces->tracer->end(new Span($request, 'request', SpanKind::Server, 0, 1));
        }

        self::assertSame(LogicException::class, $traces->sent()->span('GET')->attributes['error.type'] ?? '');
    }

    /** @return array{SentSpan, string} with what the service received */
    private static function spanOf(string $url): array
    {
        $host = substr($url, 7, (int) strpos($url, '/', 7) - 7);
        $client = new HttpRequest(Service::client([$host], tracer: ($traces = Traces::ofNothingYet())->tracer));
        $request = TraceContext::from('');
        $traces->tracer->begin($request);
        $received = '';
        $call = static function () use ($client, $url, &$received): void {
            $received = Service::headers($client->get($url))['traceparent'] ?? '';
        };

        str_ends_with($url, 'zebra') ? $call() : Answers::failureOf($call);
        $traces->tracer->end(new Span($request, 'request', SpanKind::Server, 0, 1));

        return [$traces->sent()->span('GET'), $received];
    }
}
