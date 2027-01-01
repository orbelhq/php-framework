<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Exchange;

use ArrayIterator;
use Iterator;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Observability\Log;
use Orbel\Observability\Logging\Level;
use Orbel\Observability\Logging\LogRecord;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Observability\Metrics\Steps;
use Orbel\Observability\Tracing\RequestId;

/** @internal */
final readonly class Exchange
{
    private string $id;

    public function __construct(
        public Request $request,
        public Steps $steps,
        private bool $isLocal,
        private Origins $origins,
        private RequestMetrics $metrics,
        private RequestTrace $trace,
    ) {
        $this->id = RequestId::from($request->header('X-Request-Id'))->value;
    }

    /** @return array{request_id: string, trace_id: string, span_id: string} */
    public function context(): array
    {
        return ['request_id' => $this->id, ...$this->trace->fields()];
    }

    public function send(OutgoingResponse $response): void
    {
        $this->steps->enter(RequestStep::Send);
        http_response_code($response->status);
        // Only the core and the middlewares write headers (Y8).
        header_remove();
        // PHP adds a type to an answer that has no content.
        ini_set('default_mimetype', '');
        // PHP adds this one to each text, and nobody knows it for a file.
        ini_set('default_charset', '');

        $headers = [...$this->headers(), ...$response->headers];

        foreach ($this->origins->addTo($headers, $this->request) as $name => $value) {
            header("{$name}: {$value}");
        }

        if ($this->request->method !== 'HEAD') {
            self::write($response->pieces ?? new ArrayIterator([$response->content]));
        }
    }

    /** @param Iterator<string> $pieces the rest is not read when the caller leaves */
    private static function write(Iterator $pieces): void
    {
        for ($pieces->rewind(); $pieces->valid() && connection_aborted() === 0; $pieces->next()) {
            file_put_contents('php://output', $pieces->current());
        }
    }

    public function report(OutgoingResponse $response): void
    {
        if ($this->isOnlyALook($response)) {
            $this->trace->forget();

            return;
        }

        $this->steps->record();
        $this->metrics->count($this->request, $response, $this->steps);
        $this->trace->end($this->request, $response, $this->steps);
        $this->log($response);
    }

    /** A program that watches the server comes back all the time (O3). */
    private function isOnlyALook(OutgoingResponse $response): bool
    {
        return $response->status < 400
            && ($this->request->path === '/metrics' || str_starts_with($this->request->path, '/health/'));
    }

    private function log(OutgoingResponse $response): void
    {
        $status = $response->status;
        $fields = [
            'http.request.method' => $this->request->method,
            'url.path' => $this->request->path,
            'http.response.status_code' => $status,
            'duration_ms' => $this->steps->milliseconds(),
            'http.route' => $this->steps->route,
            'error.type' => $response->errorCode,
            'event.reason' => $response->reason,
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
