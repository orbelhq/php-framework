<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use FrankenPHP\RequestBodyException;
use InvalidArgumentException;
use Orbel\Cache\Cache;
use Orbel\Database\Database;
use Orbel\Filesystem\FilesystemException;
use Orbel\Http\ProblemDetails;
use Orbel\Http\ResponseEmitter;
use Orbel\Idempotency\Keys;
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
 * After a response is sent, a worker prunes the cache once every `PRUNE_SECONDS` for all the workers of the
 * machine: the expired entries of keys never read again, such as the rate limit of a client gone, leave the disk.
 * So do the idempotency keys. Under PHP-FPM, nothing prunes: run `orbel cache prune` from cron.
 *
 * A worker serves one request at a time. Swoole with coroutines is not supported: the requests that it runs together
 * would share a connection to the database, and so a transaction.
 */
final readonly class WorkerRunner
{
    private const int PRUNE_SECONDS = 900;

    private const string PRUNE_KEY = 'orbel.cache.pruned';

    private LoggerInterface $logger;

    private PhpErrors $errors;

    private Database $database;

    private Cache $cache;

    /** The keys that the worker checks at its start, when a route is `idempotent()`. */
    private ?Keys $keys;

    private Pruner $pruner;

    private GlobalRequest $globals;

    public function __construct(private Application $app, private ResponseEmitter $emitter = new ResponseEmitter())
    {
        $wiring = new Wiring($app);
        $this->logger = $app->container->make(LoggerInterface::class);
        $this->errors = new PhpErrors(fn(): LoggerInterface => $this->logger);
        $this->database = $wiring->lazy(Database::class);
        $this->cache = $app->container->make(Cache::class);
        $this->keys = $wiring->keys();
        $this->pruner = $wiring->pruner();
        $this->globals = $app->container->make(GlobalRequest::class);
    }

    public function run(): void
    {
        PhpErrors::hidden();
        $this->errors->onFatal(fn() => $this->emitter->emitFirst(self::failed(500)));

        if (!function_exists('frankenphp_handle_request')) {
            $this->handleOne();

            return;
        }

        $this->checkKeys();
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
        $this->errors->onFatal(static fn() => null);
        $this->checkKeys();
        $this->loop(fn(): bool => $this->serveNext($next, $send));
    }

    /**
     * A worker does not start without the table that its routes need. A database that is down is another matter: the
     * worker starts, and `GET /ready` tells.
     */
    private function checkKeys(): void
    {
        $this->logged('The idempotency keys could not be checked', function (): bool {
            $this->keys?->check();

            return true;
        });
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

        $this->recheckDatabase();
        $send($this->app->handle($request));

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
            $pruneAt = $this->pruneFrom($pruneAt);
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
        $this->recheckDatabase();
        $this->emitter->emit($this->response());
    }

    /**
     * The server may have closed the connection since the last request: a restart, a night without a query.
     */
    private function recheckDatabase(): void
    {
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

    /**
     * Prunes the cache when this worker has not checked for `PRUNE_SECONDS` and no other worker pruned in the
     * current window: the first worker to count the key of the window prunes. A failure of a file or of the database is
     * logged, never thrown: the worker keeps serving. Answers when to check again.
     */
    private function pruneFrom(int $pruneAt): int
    {
        if (time() < $pruneAt) {
            return $pruneAt;
        }

        if ($this->firstInWindow()) {
            $this->prune();
        }

        return time() + self::PRUNE_SECONDS;
    }

    /**
     * A count that fails, on a full disk for one, answers true: the prune is what frees the disk.
     */
    private function firstInWindow(): bool
    {
        $key = sprintf('%s.%d', self::PRUNE_KEY, intdiv(time(), self::PRUNE_SECONDS));
        $first = fn(): bool => $this->cache->increment($key, self::PRUNE_SECONDS) === 1;

        return $this->logged('The cache prune could not be counted', $first) ?? true;
    }

    private function prune(): void
    {
        if ($this->logged('The cache could not be pruned', $this->pruner->prune(...)) === false) {
            $this->logger->warning('Some expired cache entries are left for the next prune.');
        }
    }

    /**
     * @param Closure(): bool $work
     *
     * @return ?bool null when the work failed: the error is logged
     */
    private function logged(string $failure, Closure $work): ?bool
    {
        try {
            return $work();
        } catch (FilesystemException|PDOException $error) {
            $context = ['message' => $error->getMessage(), 'exception' => $error];
            $this->logger->error($failure . ': {message}', $context);

            return null;
        }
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
