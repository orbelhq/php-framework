<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use APCUIterator;
use Orbel\Observability\Metric;
use Orbel\Observability\Metrics;

/**
 * Stops calling a service that does not work, for all the threads of this server (B24).
 *
 * @internal
 */
final readonly class Breaker
{
    private const int FAILURES = 5;

    private const string FAILURES_OF = 'orbel:failures:';

    /** The memory of the server has a fixed size, so it forgets a service that nobody calls any more. */
    private const int SECONDS_TO_REMEMBER = 3_600;

    public function __construct(private int $secondsOfAPause = 30) {}

    /** After a pause, one call goes through to try: in the same step, it starts the next pause for the others. */
    public function letThrough(string $service): void
    {
        if (!$this->isOpen($service) || $this->startPause($service)) {
            return;
        }

        $end = apcu_fetch("orbel:pause:{$service}");
        $secondsLeft = is_int($end) ? max(1, $end - time()) : 1;

        throw new ServiceUnavailable(
            "{$service} does not work. It is not called for now.",
            retryAfter: $secondsLeft,
            isPaused: true,
        );
    }

    public function isOpen(string $service): bool
    {
        // APCu is off in a terminal, where an action runs alone.
        $failures = apcu_fetch(self::FAILURES_OF . $service);

        return is_int($failures) && $failures >= self::FAILURES;
    }

    public function noteFailure(string $service): void
    {
        $failures = apcu_inc(self::FAILURES_OF . $service, ttl: self::SECONDS_TO_REMEMBER);

        if (!is_int($failures) || $failures < self::FAILURES) {
            return;
        }

        // Adding one does not make the memory last longer.
        apcu_store(self::FAILURES_OF . $service, $failures, self::SECONDS_TO_REMEMBER);
        $this->startPause($service);
    }

    public function noteAnswer(string $service): void
    {
        apcu_store(self::FAILURES_OF . $service, 0, self::SECONDS_TO_REMEMBER);
        apcu_delete("orbel:pause:{$service}");
    }

    /** Says for each service whether it is called (B26). */
    public function measure(Metrics $metrics): void
    {
        $keys = array_keys(iterator_to_array(new APCUIterator('/\A' . self::FAILURES_OF . '/', APC_ITER_KEY)));

        foreach ($keys as $key) {
            $service = substr($key, strlen(self::FAILURES_OF));
            $labels = [ServiceAddress::hostOf($service), ServiceAddress::portOf($service)];

            $metrics->set(Metric::BreakerOpen, $this->isOpen($service) ? 1 : 0, $labels);
        }
    }

    /** @return bool false when a pause already runs: a call that fails late does not make it longer */
    private function startPause(string $service): bool
    {
        return apcu_add("orbel:pause:{$service}", time() + $this->secondsOfAPause, $this->secondsOfAPause);
    }
}
