<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;
use Orbel\Observability\Tracing\Span;
use Orbel\Observability\Tracing\SpanKind;
use Orbel\Observability\Tracing\Tracer;
use Throwable;

/**
 * Shows each call to another service in the trace of the request, and gives this trace to the service (O10, O22).
 *
 * @internal
 */
final readonly class CallTrace
{
    public function __construct(private Tracer $tracer) {}

    /**
     * @param string $service such as `api.example.com:443`
     * @param Closure(string): HttpResponse $call receives what goes in `traceparent`, empty outside of a request
     */
    public function around(string $service, string $method, Closure $call): HttpResponse
    {
        $context = $this->tracer->child();

        if ($context === null || !$this->tracer->isRecording) {
            return $call($context?->traceparent() ?? '');
        }

        $start = hrtime(true);
        $result = [];

        try {
            $response = $call($context->traceparent());
            $result = self::resultOf($response, (string) $response->status);

            return $response;
        } catch (Throwable $error) {
            $isOfTheService = $error instanceof ServiceFailed || $error instanceof ServiceUnavailable;
            $result = self::resultOf($isOfTheService ? $error->response : null, $error::class);

            throw $error;
        } finally {
            $attributes = [...self::callTo($service, $method), ...$result];
            $this->tracer->add(new Span($context, $method, SpanKind::Client, $start, hrtime(true), $attributes));
        }
    }

    /** @return array<string, int|string> https://opentelemetry.io/docs/specs/semconv/http/http-spans/ */
    private static function callTo(string $service, string $method): array
    {
        return [
            'http.request.method' => $method,
            'server.address' => ServiceAddress::hostOf($service),
            'server.port' => (int) ServiceAddress::portOf($service),
        ];
    }

    /** @return array<string, int|string> */
    private static function resultOf(?HttpResponse $response, string $failure): array
    {
        $status = $response === null ? [] : ['http.response.status_code' => $response->status];
        $isRight = $response !== null && $response->status < 400;

        return $isRight ? $status : [...$status, 'error.type' => $failure];
    }
}
