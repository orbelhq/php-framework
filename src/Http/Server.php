<?php

declare(strict_types=1);

namespace Orbel\Http;

use Closure;
use Orbel\Observability\Level;
use Orbel\Observability\Log;
use Orbel\Observability\LogRecord;

/** @internal */
final class Server
{
    private ?Exchange $exchange = null;

    /** @param Closure(Request): Outcome $response */
    public function __construct(private readonly Closure $response, private readonly bool $isLocal) {}

    public function run(): void
    {
        ini_set('display_errors', '0');
        register_shutdown_function($this->handleFatalError(...));

        while (frankenphp_handle_request($this->serve(...))) {
            // The time limit of a request does not count while nobody asks.
            set_time_limit(0);
        }

        Log::stop();
    }

    private function serve(): void
    {
        $request = self::request();
        $exchange = new Exchange($request, $this->isLocal);
        $this->exchange = $exchange;

        Log::withContext($exchange->context(), function () use ($exchange, $request): void {
            $outcome = ($this->response)($request);
            $exchange->send($outcome->response);
            // The caller has its answer now, before the log is written.
            fastcgi_finish_request();
            $exchange->report($outcome);
        });

        $this->exchange = null;
    }

    /** PHP stops a request that takes too much time or memory without an exception. The caller still gets an answer. */
    private function handleFatalError(): void
    {
        $error = error_get_last();

        if ($this->exchange === null || $error === null) {
            return;
        }

        Log::write(new LogRecord(Level::Error, 'exception', 'Something failed', [
            'exception.type' => 'fatal',
            'exception.message' => $error['message'],
            'exception.stacktrace' => "{$error['file']}:{$error['line']}",
        ]));

        $outcome = Outcome::refused(Problem::internal());

        if (!headers_sent()) {
            $this->exchange->send($outcome->response);
        }

        $this->exchange->report($outcome);
    }

    private static function request(): Request
    {
        $headers = [];

        foreach (array_filter(getallheaders(), is_string(...)) as $name => $value) {
            $headers[strtolower($name)] = $value;
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        $url = $_SERVER['REQUEST_URI'] ?? null;

        return new Request(
            is_string($method) ? $method : '',
            is_string($url) ? $url : '',
            $headers,
            static fn(int $most): string => (string) file_get_contents('php://input', length: max(0, $most)),
        );
    }
}
