<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Orbel\Observability\Metrics\Metric;
use Orbel\Observability\Metrics\Metrics;

/**
 * Measures how long each service takes to answer (B26).
 *
 * @internal
 */
final readonly class CallMetrics
{
    public function __construct(private Metrics $metrics, private ServiceNames $names = new ServiceNames()) {}

    /**
     * @param ?string $service null when its address comes from outside the project
     * @param int $start as `hrtime()` says it
     */
    public function observe(?string $service, int $start, ?HttpResponse $response): void
    {
        if ($service !== null) {
            $this->names->keep($service);
        }

        // A service that gave no answer has no status.
        $labels = [$this->names->hostOf($service ?? ''), (string) $response?->status];
        $this->metrics->observe(Metric::CallDuration, (hrtime(true) - $start) / 1e9, $labels);
    }
}
