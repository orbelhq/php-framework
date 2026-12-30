<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Observability\FatalErrorFields;
use Orbel\Observability\Level;
use Orbel\Observability\Log;
use Orbel\Observability\LogRecord;
use Orbel\Observability\MemoryLimit;
use Orbel\Observability\Steps;
use Throwable;

/** @internal */
final class Server
{
    /** Not the limit of the route, whose caller already has its answer. */
    private const int MOST_SECONDS_AFTER_AN_ANSWER = 10;

    private bool $isWorking = false;

    /** None once it has its answer. */
    private ?Exchange $exchange = null;

    /**
     * @param Closure(Request, Steps): Outcome $response
     * @param Closure(): void $workAfterAnAnswer nobody waits for it
     * @param Closure(): void $stopWaiting what frees the worker from a database that does not answer
     */
    public function __construct(
        private readonly Closure $response,
        private readonly Closure $workAfterAnAnswer,
        private readonly Closure $stopWaiting,
        private readonly bool $isLocal,
        private readonly Proxies $proxies,
        private readonly Origins $origins,
        private readonly MemoryLimit $memory,
    ) {}

    public function run(Steps $start): void
    {
        ini_set('display_errors', '0');
        $this->memory->apply();
        register_shutdown_function($this->handleFatalError(...));
        $start->record();
        self::sayOnce('sys_startup', 'The server is ready', [...$start->fields(), ...$this->memory->fields()]);

        while (frankenphp_handle_request($this->serve(...))) {
            // The time limit of a request does not count while nobody asks.
            set_time_limit(0);
        }

        self::sayOnce('sys_shutdown', 'The server stops');
        Log::stop();
    }

    /**
     * All the threads start and stop together: the first one says it.
     *
     * @param array<string, float|int> $fields
     */
    private static function sayOnce(string $event, string $message, array $fields = []): void
    {
        if (apcu_add("orbel:{$event}", true)) {
            Log::info($event, $message, $fields);
        }
    }

    private function serve(): void
    {
        $request = $this->request();
        $exchange = new Exchange($request, $this->isLocal, $this->origins);
        $this->exchange = $exchange;
        $this->isWorking = true;

        Log::withContext($exchange->context(), function () use ($exchange, $request): void {
            // What the code prints would come before the answer.
            ob_start();
            $outcome = ($this->response)($request, $exchange->steps);
            self::discardOutput();
            $exchange->send($outcome->response);
            // The caller has its answer now, before the log is written.
            fastcgi_finish_request();
            $exchange->report($outcome);
        });

        $this->exchange = null;
        set_time_limit(self::MOST_SECONDS_AFTER_AN_ANSWER);
        ($this->workAfterAnAnswer)();
        $this->isWorking = false;
    }

    /** Too much time or memory, or `exit`, stops a request without an exception. The caller still gets an answer. */
    private function handleFatalError(): void
    {
        if (!$this->isWorking) {
            return;
        }

        self::discardOutput();
        ($this->stopWaiting)();

        $fields = FatalErrorFields::of(error_get_last());
        Log::write(new LogRecord(Level::Error, 'exception', 'Something failed', $fields));

        if ($this->exchange !== null) {
            self::answerAFailure($this->exchange);
        }
    }

    private static function answerAFailure(Exchange $exchange): void
    {
        $outcome = new Outcome(Problem::internal()->response());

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
