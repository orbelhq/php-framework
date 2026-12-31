<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Tracing;

use Orbel\Observability\Tracing\Span;
use Orbel\Observability\Tracing\SpanKind;
use Orbel\Observability\Tracing\TraceContext;
use Orbel\Observability\Tracing\Tracer;
use Orbel\Tests\Observability\Traces;
use PHPUnit\Framework\TestCase;

final class TracerTest extends TestCase
{
    public function testHangsEachAccessFromTheStepThatMadeIt(): void
    {
        $traces = Traces::ofNothingYet();
        $request = TraceContext::from('');
        $traces->tracer->begin($request);
        self::note($traces->tracer, 'SELECT', 12);
        self::note($traces->tracer, 'UPDATE', 20);
        self::note($traces->tracer, 'COMMIT', 40);

        $traces->tracer->end(self::span($request, 'GET', 10), [
            new Span($request->recordedChild(), 'route', SpanKind::Internal, 10, 20),
            new Span($request->recordedChild(), 'action', SpanKind::Internal, 20, 30),
        ]);

        $sent = $traces->sent();
        self::assertSame($sent->span('route')->id, $sent->span('SELECT')->parent);
        self::assertSame($sent->span('action')->id, $sent->span('UPDATE')->parent);
        self::assertSame($sent->span('GET')->id, $sent->span('COMMIT')->parent);
        self::assertSame($request->span, $sent->span('action')->parent);
    }

    public function testForgetsARequestThatNeverEnded(): void
    {
        $traces = Traces::ofNothingYet();
        $traces->tracer->begin(TraceContext::from(''));
        self::note($traces->tracer, 'SELECT', 12);
        $next = TraceContext::from('');
        $traces->tracer->begin($next);

        $traces->tracer->end(self::span($next, 'GET', 10));

        self::assertSame(['GET'], $traces->sent()->names());
    }

    public function testKeepsALimitedNumberOfSpans(): void
    {
        $traces = Traces::ofNothingYet();
        $request = TraceContext::from('');
        $traces->tracer->begin($request);

        for ($number = 0; $number < 1_005; ++$number) {
            self::note($traces->tracer, 'SELECT', $number);
        }

        $traces->tracer->end(self::span($request, 'GET', 0));

        self::assertCount(1_001, $traces->sent()->spans);
    }

    public function testHasNoTraceOutsideOfARequest(): void
    {
        $tracer = Traces::ofNothingYet()->tracer;
        $before = $tracer->child();
        $request = TraceContext::from('');
        $tracer->begin($request);
        $tracer->end(self::span($request, 'GET', 0));

        self::assertSame([null, null], [$before, $tracer->child()]);
    }

    public function testGivesTheRequestItselfWhenNobodyReceivesTheTraces(): void
    {
        $tracer = new Tracer();
        $request = TraceContext::from('');
        $tracer->begin($request);

        self::assertSame([$request, false], [$tracer->child(), $tracer->isRecording]);
    }

    public function testAsksTheNextServiceToRecordOnlyWhatIsSent(): void
    {
        $tracer = Traces::ofNothingYet()->tracer;
        $request = TraceContext::from('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01');
        $tracer->begin($request);

        self::assertStringEndsWith('-00', $request->traceparent());
        self::assertStringEndsWith('-01', $tracer->child()?->traceparent() ?? '');
    }

    private static function note(Tracer $tracer, string $name, int $start): void
    {
        $context = $tracer->child() ?? self::fail('No request runs.');
        $tracer->add(self::span($context, $name, $start));
    }

    private static function span(TraceContext $context, string $name, int $start): Span
    {
        return new Span($context, $name, SpanKind::Client, $start, $start + 1);
    }
}
