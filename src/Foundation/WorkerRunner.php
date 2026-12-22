<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use FrankenPHP\RequestBodyException;
use InvalidArgumentException;
use Orbel\Cache\Cache;
use Orbel\Config\Env;
use Orbel\Database\Database;
use Orbel\Filesystem\FilesystemException;
use Orbel\Http\ProblemDetails;
use Orbel\Http\RequestLog;
use Orbel\Http\ResponseEmitter;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Serves requests in FrankenPHP worker mode, or a single request under any other SAPI. A worker restarts
 * after `MAX_REQUESTS` requests (0, the default, for never), read from the `Env`: `.env` or the process environment,
 * where the `env` of the FrankenPHP worker directive puts it.
 * In debug, each request is logged. `run()` turns `display_errors` off: a warning or a notice of a route answers
 * `500` ({@see Application}), and a fatal error is logged, then answered `500` when nothing of a response has left
 * (see {@see PhpErrors}).
 *
 * After a response is sent, a worker prunes the cache once every `PRUNE_SECONDS` for all the workers of the
 * machine: the expired entries of keys never read again, such as the rate limit of a client gone, leave the disk.
 * Under another SAPI, `orbel cache:prune` does it from cron. The container binds the `Env`, the `Cache` and, for
 * its errors, the `LoggerInterface`, as `Application::create()` does.
 */
final readonly class WorkerRunner
{
    private const int PRUNE_SECONDS = 900;

    private const string PRUNE_KEY = 'orbel.cache.pruned';

    public function __construct(private Application $app, private ResponseEmitter $emitter = new ResponseEmitter()) {}

    public function run(): void
    {
        PhpErrors::hidden();
        new PhpErrors($this->logger(...))->onFatal(fn() => $this->emitter->emitFirst(self::failed(500)));

        if ($this->app->debug) {
            $this->app->log(new RequestLog($this->logger()));
        }

        if (!function_exists('frankenphp_handle_request')) {
            $this->handleOne();

            return;
        }

        $this->serve(frankenphp_handle_request(...));
    }

    /**
     * Serves requests until FrankenPHP stops the worker or the worker has served its maximum.
     *
     * @param Closure(callable): bool $handleRequest `frankenphp_handle_request()`
     */
    private function serve(Closure $handleRequest): void
    {
        $max = $this->app->container->make(Env::class)->int('MAX_REQUESTS');
        $pruneAt = time();

        for ($served = 0; self::below($served, $max) && $this->serveOne($handleRequest); ++$served) {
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
     * @param Closure(callable): bool $handleRequest
     */
    private function serveOne(Closure $handleRequest): bool
    {
        try {
            return $handleRequest($this->handleOne(...));
        } catch (RequestBodyException $error) {
            $this->logger()->notice('A request was dropped: {message}', ['message' => $error->getMessage()]);

            return true;
        } finally {
            gc_collect_cycles();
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
        if ($this->app->container->built(Database::class)) {
            $this->app->container->make(Database::class)->recheck();
        }
    }

    /**
     * The answer of the application, or a `400` when the request cannot be read.
     */
    private function response(): ResponseInterface
    {
        try {
            $request = $this->app->container->make(GlobalRequest::class)->read();
        } catch (InvalidArgumentException) {
            return self::failed(400, 'The request is malformed.');
        }

        return $this->app->handle($request);
    }

    /**
     * Prunes the cache when this worker has not checked for `PRUNE_SECONDS` and no other worker pruned in the
     * current window: the first worker to count the key of the window prunes. A cache or file failure is logged,
     * never thrown: the worker keeps serving. Answers when to check again.
     */
    private function pruneFrom(int $pruneAt): int
    {
        if (time() < $pruneAt) {
            return $pruneAt;
        }

        $cache = $this->app->container->make(Cache::class);

        if ($this->firstInWindow($cache)) {
            $this->prune($cache);
        }

        return time() + self::PRUNE_SECONDS;
    }

    /**
     * A count that fails, on a full disk for one, answers true: the prune is what frees the disk.
     */
    private function firstInWindow(Cache $cache): bool
    {
        $key = sprintf('%s.%d', self::PRUNE_KEY, intdiv(time(), self::PRUNE_SECONDS));
        $first = static fn(): bool => $cache->increment($key, self::PRUNE_SECONDS) === 1;

        return $this->logged('The cache prune could not be counted', $first) ?? true;
    }

    private function prune(Cache $cache): void
    {
        if ($this->logged('The cache could not be pruned', $cache->prune(...)) === false) {
            $this->logger()->warning('Some expired cache entries are left for the next prune.');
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
        } catch (FilesystemException $error) {
            $context = ['message' => $error->getMessage(), 'exception' => $error];
            $this->logger()->error($failure . ': {message}', $context);

            return null;
        }
    }

    /**
     * A problem that the application did not answer, never stored.
     */
    private static function failed(int $status, string $detail = ''): ResponseInterface
    {
        $headers = ['Cache-Control' => 'no-store'];

        return HttpSemantics::secured(ProblemDetails::response($status, $detail, headers: $headers));
    }

    private function logger(): LoggerInterface
    {
        return $this->app->container->make(LoggerInterface::class);
    }
}
