<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Orbel\Cache\Cache;
use Orbel\Filesystem\FilesystemException;
use Orbel\Http\RequestLog;
use Orbel\Http\ResponseEmitter;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Serves requests in FrankenPHP worker mode, or a single request under any other SAPI. A worker restarts
 * after `MAX_REQUESTS` requests (0, the default, for never): the `$maxRequests` argument, else the environment
 * variable, which FrankenPHP puts in `$_SERVER`; the `env` of its worker directive sets one. In debug, each
 * request is logged.
 *
 * After a response is sent, a worker prunes the cache once every `PRUNE_SECONDS` for all the workers of the
 * machine: the expired entries of keys never read again, such as the rate limit of a client gone, leave the disk.
 * Under another SAPI, `orbel cache:prune` does it from cron. The container binds the `Cache` and, for its
 * errors, the `LoggerInterface`, as `Application::create()` does.
 */
final readonly class WorkerRunner
{
    private const int PRUNE_SECONDS = 900;

    private const string PRUNE_KEY = 'orbel.cache.pruned';

    public function __construct(
        private Application $app,
        private ResponseEmitter $emitter = new ResponseEmitter(),
        private ?int $maxRequests = null,
    ) {}

    public function run(): void
    {
        if ($this->app->debug) {
            $this->app->log(new RequestLog($this->logger()));
        }

        $handle = function (): void {
            $this->emitter->emit($this->app->handle($this->createRequest()));
        };

        if (!function_exists('frankenphp_handle_request')) {
            $handle();

            return;
        }

        $max = $this->maxRequests ?? self::maxRequests();
        $pruneAt = time();

        for ($served = 0; $max === 0 || $served < $max; ++$served) {
            $keepRunning = frankenphp_handle_request($handle);
            gc_collect_cycles();

            if (!$keepRunning) {
                return;
            }

            $pruneAt = $this->pruneFrom($pruneAt);
        }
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

    private function logger(): LoggerInterface
    {
        return $this->app->container->make(LoggerInterface::class);
    }

    private static function maxRequests(): int
    {
        $value = $_SERVER['MAX_REQUESTS'] ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }

    private function createRequest(): ServerRequestInterface
    {
        $factory = new Psr17Factory();

        return new ServerRequestCreator($factory, $factory, $factory, $factory)->fromGlobals();
    }
}
