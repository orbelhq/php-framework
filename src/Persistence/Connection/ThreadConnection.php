<?php

declare(strict_types=1);

namespace Orbel\Persistence\Connection;

use APCUIterator;
use Closure;
use Orbel\Observability\Metrics\Metric;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Engine\OpenConnection;

/**
 * The only connection that a thread keeps to a database. It says to the other threads whether it is used.
 *
 * @internal
 */
final class ThreadConnection
{
    private const string KEYS = 'orbel:connection:';

    private const string IDLE = 'idle';

    private const string USED = 'used';

    public private(set) ?OpenConnection $server = null;

    /** A read can hold several statements. */
    private int $users = 0;

    private bool $isInTransaction = false;

    private readonly string $name;

    public function __construct(private readonly Metrics $metrics)
    {
        $this->name = bin2hex(random_bytes(8));
    }

    /** @param Closure(): OpenConnection $open */
    public function take(Closure $open): OpenConnection
    {
        $start = hrtime(true);
        $server = $this->server ??= $open();

        if (!$this->isUsed()) {
            $this->metrics->observe(Metric::ConnectionWait, (hrtime(true) - $start) / 1e9);
        }

        $this->users++;
        $this->show();

        return $server;
    }

    public function giveBack(): void
    {
        $this->users--;
        $this->show();
    }

    public function beginTransaction(): void
    {
        $this->isInTransaction = true;
        $this->show();
    }

    public function endTransaction(): void
    {
        $this->isInTransaction = false;
        $this->show();
    }

    public function close(): void
    {
        $this->server = null;
        $this->show();
    }

    public static function measure(Metrics $metrics): void
    {
        $keys = array_keys(iterator_to_array(new APCUIterator('/\A' . self::KEYS . '/', APC_ITER_KEY)));
        apcu_delete(array_values(array_filter($keys, self::isOfAProcessThatEnded(...))));
        $states = (array) apcu_fetch($keys);

        foreach ([self::IDLE, self::USED] as $state) {
            $metrics->set(Metric::ConnectionCount, count(array_keys($states, $state, true)), [$state]);
        }
    }

    private function isUsed(): bool
    {
        return $this->users > 0 || $this->isInTransaction;
    }

    private function show(): void
    {
        // The processes of a worker are copies of the same one.
        $key = self::KEYS . posix_getpid() . ':' . $this->name;

        $this->server === null
            ? apcu_delete($key)
            : apcu_store($key, $this->isUsed() ? self::USED : self::IDLE);
    }

    /** A process of the worker that was killed did not say that its connection is gone. */
    private static function isOfAProcessThatEnded(string $key): bool
    {
        return !posix_kill((int) substr($key, strlen(self::KEYS)), 0);
    }
}
