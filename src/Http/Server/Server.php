<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Config\MemoryLimit;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Exchange\Exchange;
use Orbel\Http\Server\Exchange\Exchanges;
use Orbel\Http\Server\Exchange\Shutdown;
use Orbel\Observability\Log;
use Orbel\Observability\Metrics\Steps;

/** @internal */
final class Server
{
    /** `Sending` stops before. This one is for what it cannot stop, such as a disk that does not answer. */
    private const int MOST_SECONDS_TO_SEND = 360;

    /** Not the limit of the route, whose caller already has its answer. */
    private const int MOST_SECONDS_AFTER_AN_ANSWER = 10;

    private bool $isWorking = false;

    /** None once it has its answer. */
    private ?Exchange $exchange = null;

    /**
     * @param Closure(Request, Steps): OutgoingResponse $response
     * @param Closure(): void $workAfterAnAnswer nobody waits for it
     * @param Closure(): void $stopWaiting what frees the worker from a database that does not answer
     */
    public function __construct(
        private readonly Closure $response,
        private readonly Closure $workAfterAnAnswer,
        private readonly Closure $stopWaiting,
        private readonly Exchanges $exchanges,
        private readonly MemoryLimit $memory,
    ) {}

    public function run(Steps $start): void
    {
        $this->prepare();
        $start->record();
        self::sayOnce('sys_startup', 'The server is ready', [...$start->fields(), ...$this->memory->fields()]);
        $this->answerEachRequest();
        self::sayOnce('sys_shutdown', 'The server stops');
        Log::stop();
    }

    /** For a thread that only helps the ones of the API, which say when the server starts and stops. */
    public function runInSilence(): void
    {
        $this->prepare();
        $this->answerEachRequest();
        Log::stop();
    }

    private function prepare(): void
    {
        ini_set('display_errors', '0');
        $this->memory->apply();
        register_shutdown_function($this->handleFatalError(...));
    }

    private function answerEachRequest(): void
    {
        while (frankenphp_handle_request($this->serve(...))) {
            // The time limit of a request does not count while nobody asks.
            set_time_limit(0);
            // PHP would keep the memory of a large request for the next one, in each thread (M3).
            gc_mem_caches();
        }

        new Shutdown()->begin();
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
        $exchange = $this->exchanges->open();
        $this->exchange = $exchange;
        $this->isWorking = true;

        Log::withContext($exchange->context(), function () use ($exchange): void {
            // What the code prints would come before the answer.
            ob_start();
            $response = ($this->response)($exchange->request, $exchange->steps);
            self::discardOutput();
            set_time_limit(self::MOST_SECONDS_TO_SEND);
            $exchange->send($response);
            // The caller has its answer now, before the log is written.
            fastcgi_finish_request();
            $exchange->report($response);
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

        // An interrupted statement of PostgreSQL leaves one, which would turn a warning of this answer into an error.
        set_error_handler(null);
        self::discardOutput();
        ($this->stopWaiting)();

        Log::fatalError(error_get_last());

        if ($this->exchange !== null) {
            self::answerAFailure($this->exchange);
        }
    }

    private static function answerAFailure(Exchange $exchange): void
    {
        $response = Problem::internal()->response();

        if (!headers_sent()) {
            $exchange->send($response);
        }

        $exchange->report($response);
    }

    private static function discardOutput(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
    }
}
