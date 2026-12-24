<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use FrankenPHP\RequestBodyException;
use InvalidArgumentException;
use Orbel\Cache\Cache;
use Orbel\Database\Database;
use Orbel\Http\ProblemDetails;
use Orbel\Http\ResponseEmitter;
use Orbel\Idempotency\Keys;
use Orbel\Log\ThrowableContext;
use PDOException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Serves requests in FrankenPHP worker mode, or a single request under any other SAPI. A FrankenPHP worker restarts
 * after `MAX_REQUESTS` requests (0, the default, for never), read from the `Env`: `.env` or the process environment,
 * where the `env` of the FrankenPHP worker directive puts it.
 * `run()` and `serve()` turn `display_errors` off: a warning or a notice of a route
 * answers `500` ({@see Application}), and a fatal error is logged (see {@see PhpErrors}). `run()` then answers it `500`
 * when nothing of a response has left.
 *
 * After a response is sent, a worker prunes what has expired ({@see WorkerPrune}): the entries of the cache, the rows
 * of the sessions, of the counts and of the idempotency keys. Under PHP-FPM, nothing prunes: run `orbel cache prune`
 * from cron.
 *
 * A worker serves one request at a time. Swoole with coroutines is not supported: the requests that it runs together
 * would share a connection to the database, and so a transaction.
 */
final readonly class WorkerRunner
{
    private LoggerInterface $logger;

    private PhpErrors $errors;

    private Database $database;

    /** How long a statement of a request may run, in seconds; 0 for no limit. A command has none. */
    private int $databaseTimeout;

    /** The keys that the worker checks at its start, when a route is `idempotent()`. */
    private ?Keys $keys;

    private WorkerPrune $prune;

    private GlobalRequest $globals;

    private OpenRequest $open;

    public function __construct(private Application $app, private ResponseEmitter $emitter = new ResponseEmitter())
    {
        $wiring = new Wiring($app);
        $this->logger = $wiring->logger();
        $this->errors = new PhpErrors(fn(): LoggerInterface => $this->logger);
        $this->database = $wiring->lazy(Database::class);
        $this->databaseTimeout = self::timeout($app->env->int('DATABASE_TIMEOUT', 30));
        $this->keys = $wiring->keys();
        $this->prune = new WorkerPrune($app->container->make(Cache::class), $wiring->pruner(), $this->logger);
        $this->globals = $app->container->make(GlobalRequest::class);
        $this->open = new OpenRequest();
    }

    /**
     * @throws InvalidArgumentException when it is below 0, which stops the start
     */
    private static function timeout(int $seconds): int
    {
        return $seconds >= 0
            ? $seconds
            : throw new InvalidArgumentException(sprintf('DATABASE_TIMEOUT must be 0 or more, not %d.', $seconds));
    }

    public function run(): void
    {
        PhpErrors::hidden();
        $this->errors->onStop($this->open, fn() => $this->emitter->emitFirst(self::failed(500)));

        if (!isset($_SERVER['FRANKENPHP_WORKER'])) {
            $this->handleOne();

            return;
        }

        $this->start();
        $handleRequest = frankenphp_handle_request(...);
        $max = $this->app->env->int('MAX_REQUESTS');
        $this->loop(fn(): bool => $this->serveOne($handleRequest), $max);
    }

    /**
     * Serves the requests of a server that hands them over as PSR-7, one at a time, such as RoadRunner:
     *
     * ```php
     * $psr7 = new PSR7Worker(Worker::create(), $factory, $factory, $factory);
     * new WorkerRunner($app)->serve($psr7->waitRequest(...), $psr7->respond(...));
     * ```
     *
     * It does what FrankenPHP gets from {@see run()}: the connection to the database is checked before each request,
     * the cache pruned after a response, a malformed request answered `400` and a fatal error logged.
     *
     * The server alone ends the worker, and `MAX_REQUESTS` does not apply: a worker that left by itself would lose
     * the request that the server is handing over. RoadRunner restarts a worker after `http.pool.max_jobs` requests,
     * and answers `500` itself after a fatal error.
     *
     * @param Closure(): ?ServerRequestInterface $next waits for a request; null ends the worker, and an
     *                                                 `InvalidArgumentException` of PSR-7 is a malformed request
     * @param Closure(ResponseInterface): mixed $send
     */
    public function serve(Closure $next, Closure $send): void
    {
        PhpErrors::hidden();
        $this->errors->onStop($this->open, static fn() => null);
        $this->start();
        $this->loop(fn(): bool => $this->serveNext($next, $send));
    }

    /**
     * What a worker checks before its first request: under PHP-FPM, every request would pay for it.
     */
    private function start(): void
    {
        new Ports($this->app)->check();
        $this->checkKeys();
    }

    /**
     * A worker does not start without the table that its routes need. A database that is down is another matter: the
     * worker starts, and `GET /ready` tells. The connection that it opens serves the requests: it has their limit.
     */
    private function checkKeys(): void
    {
        try {
            $this->database->limit($this->databaseTimeout);
            $this->keys?->check();
        } catch (PDOException $error) {
            $context = ['message' => ThrowableContext::message($error), 'exception' => $error];
            $this->logger->error('The idempotency keys could not be checked: {message}', $context);
        }
    }

    /**
     * Serves the next request that the server hands over; false when the server stops the worker.
     *
     * @param Closure(): ?ServerRequestInterface $next
     * @param Closure(ResponseInterface): mixed $send
     */
    private function serveNext(Closure $next, Closure $send): bool
    {
        try {
            $request = $next();
        } catch (InvalidArgumentException) {
            $send(self::malformed());

            return true;
        }

        if ($request === null) {
            return false;
        }

        $this->open->during(function () use ($request, $send): void {
            $this->recheckDatabase();
            $send($this->app->handle($request));
        });

        return true;
    }

    /**
     * Serves requests until the server stops the worker or the worker has served its maximum, 0 for none.
     *
     * @param Closure(): bool $serve serves one request; false when the server stops the worker
     */
    private function loop(Closure $serve, int $max = 0): void
    {
        $pruneAt = time();

        for ($served = 0; self::below($served, $max) && $serve(); ++$served) {
            gc_collect_cycles();
            $pruneAt = $this->prune->after($pruneAt);
        }
    }

    private static function below(int $served, int $max): bool
    {
        return $max === 0 || $served < $max;
    }

    /**
     * Serves one request; false when FrankenPHP stops the worker. FrankenPHP itself answers `400` to a request whose
     * body is cut short: it is logged, and the worker goes on.
     *
     * @param Closure(callable): bool $handleRequest `frankenphp_handle_request()`
     */
    private function serveOne(Closure $handleRequest): bool
    {
        try {
            return $handleRequest($this->handleOne(...));
        } catch (RequestBodyException $error) {
            $this->logger->notice('A request was dropped: {message}', ['message' => $error->getMessage()]);

            return true;
        }
    }

    private function handleOne(): void
    {
        $this->open->during(function (): void {
            $this->recheckDatabase();
            $this->emitter->emit($this->response());
        });
    }

    /**
     * The server may have closed the connection since the last request: a restart, a night without a query.
     */
    private function recheckDatabase(): void
    {
        $this->database->limit($this->databaseTimeout);
        $this->database->recheck();
    }

    /**
     * The answer of the application, or a `400` when the request cannot be read.
     */
    private function response(): ResponseInterface
    {
        try {
            $request = $this->globals->read();
        } catch (InvalidArgumentException) {
            return self::malformed();
        }

        return $this->app->handle($request);
    }

    private static function malformed(): ResponseInterface
    {
        return self::failed(400, 'The request is malformed.');
    }

    /**
     * A problem that the application did not answer, never stored.
     */
    private static function failed(int $status, string $detail = ''): ResponseInterface
    {
        $response = ProblemDetails::response($status, $detail)->withHeader('Cache-Control', 'no-store');

        return HttpSemantics::secured($response);
    }
}
