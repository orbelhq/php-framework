<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Observability\Level;
use Orbel\Observability\Log;
use Orbel\Observability\LogRecord;
use Throwable;

/** @internal */
final class Server
{
    private const int FATAL = E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR;

    private ?Exchange $exchange = null;

    /**
     * @param Closure(Request): Outcome $response
     * @param Closure(): void $stopWaiting what frees the worker from a database that does not answer
     */
    public function __construct(
        private readonly Closure $response,
        private readonly Closure $stopWaiting,
        private readonly bool $isLocal,
        private readonly Proxies $proxies,
    ) {}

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
        $request = $this->request();
        $exchange = new Exchange($request, $this->isLocal);
        $this->exchange = $exchange;

        Log::withContext($exchange->context(), function () use ($exchange, $request): void {
            // What the code prints would come before the answer.
            ob_start();
            $outcome = ($this->response)($request);
            self::discardOutput();
            $exchange->send($outcome->response);
            // The caller has its answer now, before the log is written.
            fastcgi_finish_request();
            $exchange->report($outcome);
        });

        $this->exchange = null;
    }

    /** Too much time or memory, or `exit`, stops a request without an exception. The caller still gets an answer. */
    private function handleFatalError(): void
    {
        $exchange = $this->exchange;

        if ($exchange === null) {
            return;
        }

        self::discardOutput();
        ($this->stopWaiting)();

        Log::write(new LogRecord(Level::Error, 'exception', 'Something failed', self::fatalError()));

        $outcome = Outcome::refused(Problem::internal());

        if (!headers_sent()) {
            $exchange->send($outcome->response);
        }

        $exchange->report($outcome);
    }

    private static function discardOutput(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
    }

    /** @return array<string, string> */
    private static function fatalError(): array
    {
        $error = error_get_last();

        if ($error === null || ($error['type'] & self::FATAL) === 0) {
            return ['exception.type' => 'exit', 'exception.message' => 'The code called exit() during a request.'];
        }

        return [
            'exception.type' => 'fatal',
            'exception.message' => $error['message'],
            'exception.stacktrace' => "{$error['file']}:{$error['line']}",
        ];
    }

    private function request(): Request
    {
        $headers = [];

        foreach (array_filter(getallheaders(), is_string(...)) as $name => $value) {
            // PHP makes a number of a name such as `123`.
            $headers[strtolower((string) $name)] = $value;
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        $url = $_SERVER['REQUEST_URI'] ?? null;
        $connected = $_SERVER['REMOTE_ADDR'] ?? null;

        return new Request(
            is_string($method) ? $method : '',
            is_string($url) ? $url : '',
            $headers,
            self::body(...),
            $this->proxies->clientIp(is_string($connected) ? $connected : '', $headers['x-forwarded-for'] ?? ''),
        );
    }

    private static function body(int $maxBytes): string
    {
        try {
            return (string) file_get_contents('php://input', length: max(0, $maxBytes));
        } catch (Throwable) {
            // FrankenPHP refuses to read a body that the caller did not finish.
            throw new Problem(400, 'invalid_json', 'The body stopped before its end.');
        }
    }
}
