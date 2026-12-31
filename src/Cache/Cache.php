<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use InvalidArgumentException;
use Orbel\Persistence\Connection\ReadSide;
use Orbel\Persistence\Transaction\Transaction;

/** Keeps for a moment what a query read (R4). */
final readonly class Cache
{
    private const int LONGEST_SECONDS = 365 * 86_400;

    /** @internal */
    public function __construct(
        private CacheDriver $driver,
        private Transaction $transaction,
        private ReadSide $reads,
    ) {}

    /**
     * Runs the query only when nothing is kept by this name. The name of a private value holds its user.
     *
     * `remember('best-sellers', 60, fn() => …)->list(ProductView::class)`.
     *
     * @param Closure(): mixed $query
     */
    public function remember(string $name, int $seconds, Closure $query): RememberedQuery
    {
        if ($seconds < 1 || $seconds > self::LONGEST_SECONDS) {
            throw new InvalidArgumentException(
                "\"{$name}\" cannot be kept for {$seconds} seconds. Write 1 to " . self::LONGEST_SECONDS . ' (R4).',
            );
        }

        // The others would receive what is not stored yet, or what is already old.
        $isPrivate = $this->transaction->isOpen || $this->reads->isOfOneMoment() || $this->reads->isOfTheCopy();

        return new RememberedQuery($query, $isPrivate ? null : new Entry($this->driver, self::keyOf($name), $seconds));
    }

    /** Call it in a repository, beside what changes. It is done once the change is stored. */
    public function forget(string $name): void
    {
        $forget = function () use ($name): void {
            $this->driver->remove(self::keyOf($name));
        };

        $this->transaction->isOpen ? $this->transaction->afterCommit($forget) : $forget();
    }

    /** Each store accepts it, whatever the project writes. */
    private static function keyOf(string $name): string
    {
        return hash('sha256', $name);
    }
}
