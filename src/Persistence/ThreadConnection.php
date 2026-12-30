<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use APCUIterator;
use Closure;
use Orbel\Observability\Metric;
use Orbel\Observability\Metrics;
use Orbel\Persistence\Engine\OpenConnection;

/**
 * The only connection that a thread keeps to a database. It says to the other threads whether it is used.
 *
 * @internal
 */
final class ThreadConnection
{
    private const string PLACES = 'orbel:connection:';

    private const string IDLE = 'idle';

    private const string USED = 'used';

    public private(set) ?OpenConnection $server = null;

    private readonly string $place;

    /** A read can hold several statements. */
    private int $users = 0;

    private bool $isInTransaction = false;

    public function __construct(private readonly Metrics $metrics)
    {
        $this->place = self::PLACES . bin2hex(random_bytes(8));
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
        $places = array_keys(iterator_to_array(new APCUIterator('/\A' . self::PLACES . '/', APC_ITER_KEY)));
        $states = (array) apcu_fetch($places);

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
        $this->server === null
            ? apcu_delete($this->place)
            : apcu_store($this->place, $this->isUsed() ? self::USED : self::IDLE);
    }
}
