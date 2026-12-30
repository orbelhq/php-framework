<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\Request;
use Orbel\Http\Message\Response;
use Orbel\Observability\Level;
use Orbel\Observability\Log;
use Orbel\Observability\LogRecord;
use Orbel\Observability\RequestId;
use Orbel\Observability\TraceContext;

/** @internal */
final readonly class Exchange
{
    private int $start;

    private string $id;

    public function __construct(private Request $request, private bool $isLocal)
    {
        $this->start = hrtime(true);
        $this->id = RequestId::from($request->header('X-Request-Id'))->value;
    }

    /** @return array{request_id: string, trace_id: string, span_id: string} */
    public function context(): array
    {
        return ['request_id' => $this->id, ...TraceContext::from($this->request->header('traceparent'))->fields()];
    }

    public function send(Response $response): void
    {
        http_response_code($response->status);
        header_remove('X-Powered-By');
        // PHP adds a type to an answer that has no content.
        ini_set('default_mimetype', '');

        foreach ([...$response->headers, ...$this->headers()] as $name => $value) {
            header("{$name}: {$value}");
        }

        if ($this->request->method !== 'HEAD') {
            file_put_contents('php://output', $response->content);
        }
    }

    public function report(Outcome $outcome): void
    {
        $status = $outcome->response->status;

        if ($status < 400 && str_starts_with($this->request->path, '/health/')) {
            return;
        }

        $fields = [
            'http.request.method' => $this->request->method,
            'url.path' => $this->request->path,
            'http.response.status_code' => $status,
            'duration_ms' => round((hrtime(true) - $this->start) / 1e6, 1),
            'http.route' => $outcome->route,
            'error.type' => $outcome->response->errorCode,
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
