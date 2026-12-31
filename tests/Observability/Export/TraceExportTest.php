<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Export;

use InvalidArgumentException;
use Orbel\Observability\Export\ServiceResource;
use Orbel\Observability\Export\TraceExport;
use Orbel\Observability\Tracing\Span;
use Orbel\Observability\Tracing\SpanKind;
use Orbel\Observability\Tracing\TraceContext;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Observability\Traces;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TraceExportTest extends TestCase
{
    #[TestWith(['https://otlp.example.com:4318', 'https://otlp.example.com:4318/v1/traces'], 'at the root')]
    #[TestWith(['https://example.com/otlp/', 'https://example.com/otlp/v1/traces'], 'in a folder')]
    #[TestWith(['http://10.0.0.7:4318', 'http://10.0.0.7:4318/v1/traces'], 'without encryption')]
    public function testFindsWhereTheTracesGo(string $endpoint, string $expected): void
    {
        self::assertSame($expected, TraceExport::to($endpoint, new ServiceResource())->url);
    }

    #[TestWith(['somewhere'], 'no address')]
    #[TestWith(['grpc://otlp.example.com:4317'], 'another protocol')]
    #[TestWith(['https://ada:secret@otlp.example.com'], 'a password')]
    #[TestWith(['https://otlp.example.com?key=a'], 'a query')]
    #[TestWith(['https://otlp.example.com#a'], 'a fragment')]
    public function testRefusesAnAddressThatIsNotOne(string $endpoint): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('OTEL_EXPORTER_OTLP_ENDPOINT is written like');

        TraceExport::to($endpoint, new ServiceResource());
    }

    public function testWritesWhatTheProtocolAsks(): void
    {
        $traces = Traces::ofNothingYet();
        $context = TraceContext::from('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01');
        $now = hrtime(true);
        $traces->export->keep([new Span($context, 'GET', SpanKind::Client, $now, $now + 5, ['a' => 'b', 'c' => 7])]);

        $message = $traces->export->next();

        self::assertSame([[], 'application/json'], [$message?->headers, $message?->type]);
        self::assertStringMatchesFormat(<<<TEXT
            {"resourceSpans":[{"resource":{"attributes":[{"key":"service.name","value":{"stringValue":"shop"}},%s]},
            "scopeSpans":[{"spans":[{"traceId":"4bf92f3577b34da6a3ce929d0e0e4736","spanId":"{$context->span}",
            "parentSpanId":"00f067aa0ba902b7","name":"GET","kind":3,"startTimeUnixNano":"%d","endTimeUnixNano":"%d",
            "attributes":[{"key":"a","value":{"stringValue":"b"}},{"key":"c","value":{"intValue":"7"}}]}]}]}]}
            TEXT, str_replace([',"scopeSpans"', ',"parentSpanId"', ',"attributes":[{"key":"a"'], [
            ",\n\"scopeSpans\"", ",\n\"parentSpanId\"", ",\n\"attributes\":[{\"key\":\"a\"",
        ], $message->body ?? ''));
    }

    public function testCountsTheTimeFrom1970(): void
    {
        $traces = Traces::ofNothingYet();
        $now = hrtime(true);
        $traces->export->keep([new Span(TraceContext::from(''), 'GET', SpanKind::Client, $now, $now + 5_000)]);

        $span = $traces->sent()->span('GET');

        self::assertEqualsWithDelta(microtime(true), $span->time->start / 1e9, 1);
        self::assertSame(5_000, $span->time->end - $span->time->start);
    }

    public function testSendsSeveralTracesTogether(): void
    {
        $traces = Traces::ofNothingYet();
        array_map(static fn() => self::keepOne($traces), range(1, 5));

        self::assertCount(5, $traces->sent()->spans);
        self::assertTrue($traces->export->isEmpty());
    }

    public function testCutsWhatIsTooBigForOneMessage(): void
    {
        $traces = Traces::ofNothingYet();
        array_map(static fn() => self::keepOne($traces, str_repeat('a', 400_000)), range(1, 5));

        self::assertCount(3, $traces->sent()->spans);
        self::assertCount(2, $traces->sent()->spans);
        self::assertNull($traces->export->next());
    }

    public function testSaysInTheLogsThatTracesAreLost(): void
    {
        $logs = Reader::ofTheLogs();

        Traces::ofNothingYet()->export->logLoss('503');

        $line = $logs->lines()[0] ?? [];
        self::assertSame(
            ['otlp.failed', 'warn', '503'],
            [$line['event.name'] ?? '', $line['level'] ?? '', $line['error.type'] ?? ''],
        );
    }

    private static function keepOne(Traces $traces, string $name = 'GET'): void
    {
        $traces->export->keep([new Span(TraceContext::from(''), $name, SpanKind::Client, 0, 1)]);
    }
}
