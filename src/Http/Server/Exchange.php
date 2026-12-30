<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Observability\Level;
use Orbel\Observability\Log;
use Orbel\Observability\LogRecord;
use Orbel\Observability\RequestId;
use Orbel\Observability\RequestStep;
use Orbel\Observability\Steps;
use Orbel\Observability\TraceContext;

/** @internal */
final readonly class Exchange
{
    public Steps $steps;

    private string $id;

    public function __construct(
        public Request $request,
        private bool $isLocal,
        private Origins $origins,
        private RequestMetrics $metrics,
    ) {
        $this->steps = Steps::ofARequest();
        $this->id = RequestId::from($request->header('X-Request-Id'))->value;
    }

    /** @return array{request_id: string, trace_id: string, span_id: string} */
    public function context(): array
    {
        return ['request_id' => $this->id, ...TraceContext::from($this->request->header('traceparent'))->fields()];
    }

    public function send(OutgoingResponse $response): void
    {
        $this->steps->enter(RequestStep::Send);
        http_response_code($response->status);
        // Only the core and the middlewares write headers (Y8).
        header_remove();
        // PHP adds a type to an answer that has no content.
        ini_set('default_mimetype', '');

        $headers = [...$response->headers, ...$this->headers()];

        foreach ($this->origins->addTo($headers, $this->request) as $name => $value) {
            header("{$name}: {$value}");
        }

        if ($this->request->method !== 'HEAD') {
            file_put_contents('php://output', $response->content);
        }
    }

    public function report(Outcome $outcome): void
    {
        if ($this->isOnlyALook($outcome)) {
            return;
        }

        $this->steps->record();
        $this->metrics->count($this->request, $outcome, $this->steps);
        $this->log($outcome);
    }

    /** A program that watches the server comes back all the time (O3). */
    private function isOnlyALook(Outcome $outcome): bool
    {
        return $outcome->response->status < 400
            && ($this->request->path === '/metrics' || str_starts_with($this->request->path, '/health/'));
    }

    private function log(Outcome $outcome): void
    {
        $status = $outcome->response->status;
        $fields = [
            'http.request.method' => $this->request->method,
            'url.path' => $this->request->path,
            'http.response.status_code' => $status,
            'duration_ms' => $this->steps->milliseconds(),
            'http.route' => $outcome->route,
            'error.type' => $outcome->response->errorCode,
            ...$this->steps->slowFields(),
        ];

        $known = array_filter($fields, static fn(float|int|string $value): bool => $value !== '');
        $level = $status >= 500 ? Level::Error : Level::Info;

        Log::write(new LogRecord($level, 'http.request', 'HTTP request', $known));
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        $headers = ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Request-Id' => $this->id];

        return $this->isLocal ? $headers : [...$headers, 'Strict-Transport-Security' => 'max-age=31536000'];
    }
}
