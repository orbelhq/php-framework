<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use Generator;
use Orbel\Cache\Cache;
use Orbel\Log\ThrowableContext;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Prunes what has expired once every `SECONDS` for all the workers of the machine: the keys never read again, such as
 * the rate limit of a client gone, leave the disk and the database. A prune stops after the file or the table that
 * passes a second, and the worker serves requests before it goes on: a cache of a million files never holds it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class WorkerPrune
{
    private const int SECONDS = 300;

    /** How long the worker serves requests before it goes on with a prune, in seconds. */
    private const int PAUSE = 5;

    /** How long the worker prunes at once, in nanoseconds. */
    private const int BUDGET = 1_000_000_000;

    private const string KEY = 'orbel.cache.pruned';

    /** @var ?Generator<int, null, void, bool> the prune that this worker has begun */
    private ?Generator $pass = null;

    public function __construct(
        private readonly Cache $cache,
        private readonly Pruner $pruner,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Goes on with the prune of this worker, or begins one when it has not checked for `SECONDS` and no other worker
     * pruned in the current window: the first worker to count the key of the window does. A failure of a file, of the
     * database or of a service of the project is logged, never thrown: the worker keeps serving.
     *
     * @param int $time when to check, which was given by the last call
     *
     * @return int when to check again
     */
    public function after(int $time): int
    {
        if (time() < $time) {
            return $time;
        }

        $pass = $this->pass ?? $this->begun();
        $this->pass = $pass === null ? null : $this->advance($pass);

        return time() + ($this->pass === null ? self::SECONDS : self::PAUSE);
    }

    /**
     * @return ?Generator<int, null, void, bool> null when another worker prunes in this window
     */
    private function begun(): ?Generator
    {
        return $this->firstInWindow() ? $this->pruner->pass() : null;
    }

    /**
     * A count that fails, on a full disk for one, answers true: the prune is what frees the disk.
     */
    private function firstInWindow(): bool
    {
        $key = sprintf('%s.%d', self::KEY, intdiv(time(), self::SECONDS));
        $first = fn(): bool => $this->cache->increment($key, self::SECONDS) === 1;

        return $this->logged('The cache prune could not be counted', $first) ?? true;
    }

    /**
     * @param Generator<int, null, void, bool> $pass
     *
     * @return ?Generator<int, null, void, bool> what is left of it; null when it is over, or failed
     */
    private function advance(Generator $pass): ?Generator
    {
        $isOver = $this->logged('The cache could not be pruned', static fn(): bool => self::isOver($pass));

        if ($isOver === true && !$pass->getReturn()) {
            $this->logger->warning('Some expired cache entries are left for the next prune.');
        }

        return $isOver === false ? $pass : null;
    }

    /**
     * Whether the prune ends within the budget.
     *
     * @param Generator<int, null, void, bool> $pass
     */
    private static function isOver(Generator $pass): bool
    {
        $end = hrtime(true) + self::BUDGET;

        while ($pass->valid() && hrtime(true) < $end) {
            $pass->next();
        }

        return !$pass->valid();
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
        } catch (Throwable $error) {
            $context = ['message' => ThrowableContext::message($error), 'exception' => $error];
            $this->logger->error($failure . ': {message}', $context);

            return null;
        }
    }
}
