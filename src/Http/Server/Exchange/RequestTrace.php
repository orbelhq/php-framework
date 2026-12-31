<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Exchange;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Observability\Metrics\Steps;
use Orbel\Observability\Metrics\StepTime;
use Orbel\Observability\Tracing\Span;
use Orbel\Observability\Tracing\SpanKind;
use Orbel\Observability\Tracing\TraceContext;
use Orbel\Observability\Tracing\Tracer;

/**
 * Shows a request and its steps to who receives the traces (O22).
 *
 * @internal
 */
final readonly class RequestTrace
{
    private function __construct(private Tracer $tracer, private TraceContext $context) {}

    public static function begin(Tracer $tracer, string $traceparent): self
    {
        $context = TraceContext::from($traceparent);
        $tracer->begin($context);

        return new self($tracer, $context);
    }

    /** @return array{trace_id: string, span_id: string} */
    public function fields(): array
    {
        return $this->context->fields();
    }

    /** A program that watches the server comes back all the time. */
    public function forget(): void
    {
        $this->tracer->forget();
    }

    public function end(Request $request, OutgoingResponse $response, Steps $steps): void
    {
        if (!$this->tracer->isRecording) {
            $this->forget();

            return;
        }

        $method = RequestMetrics::knownMethod($request->method);
        $this->tracer->end(new Span(
            $this->context,
            self::nameOf($method, $steps->route),
            SpanKind::Server,
            array_first($steps->times)->start ?? 0,
            array_last($steps->times)->end ?? 0,
            self::attributes($method, $response, $steps->route),
        ), array_map($this->step(...), $steps->times));
    }

    /** https://opentelemetry.io/docs/specs/semconv/http/http-spans/#name */
    private static function nameOf(string $method, string $route): string
    {
        $word = $method === RequestMetrics::OTHER ? 'HTTP' : $method;

        return rtrim("{$word} {$route}");
    }

    private function step(StepTime $time): Span
    {
        $context = $this->context->recordedChild();

        return new Span($context, $time->step, SpanKind::Internal, $time->start, $time->end);
    }

    /** @return array<string, int|string> https://opentelemetry.io/docs/specs/semconv/http/http-spans/ */
    private static function attributes(string $method, OutgoingResponse $response, string $route): array
    {
        return array_filter([
            'http.request.method' => $method,
            'http.route' => $route,
            'http.response.status_code' => $response->status,
            'error.type' => $response->status >= 500 ? $response->errorCode : '',
        ], static fn(int|string $value): bool => $value !== '');
    }
}
