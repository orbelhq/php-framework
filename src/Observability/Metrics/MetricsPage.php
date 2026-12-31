<?php

declare(strict_types=1);

namespace Orbel\Observability\Metrics;

use Closure;
use Orbel\Observability\Log;
use Prometheus\MetricFamilySamples;
use Prometheus\RenderTextFormat;
use Throwable;

/**
 * What Prometheus reads: the numbers that the program counted, with the ones that are only known now.
 *
 * @internal
 */
final readonly class MetricsPage
{
    /** @param list<Closure(Metrics): void> $measures each one gives its numbers of now */
    public function __construct(private Metrics $counted, private array $measures) {}

    /** @return string in the text format of Prometheus */
    public function text(): string
    {
        $now = Metrics::empty();

        foreach ($this->measures as $measure) {
            try {
                $measure($now);
            } catch (Throwable $error) {
                // A database that does not answer hides its own numbers, and not the other ones.
                Log::exception($error);
            }
        }

        $samples = [...$this->counted->samples(), ...$now->samples()];
        $isObserved = static fn(MetricFamilySamples $one): bool => $one->getName() === Metric::ConnectionWait->value;

        if (!array_any($samples, $isObserved)) {
            $samples[] = self::neverObserved(Metric::ConnectionWait);
        }

        return new RenderTextFormat()->render($samples);
    }

    /** The package shows a histogram without labels only after its first time, and the rules want it before (O18). */
    private static function neverObserved(Metric $metric): MetricFamilySamples
    {
        $line = static fn(string $end, array $labels = []): array => [
            'name' => $metric->value . $end,
            'labelNames' => array_keys($labels),
            'labelValues' => array_values($labels),
            'value' => 0,
        ];
        $buckets = array_map(
            static fn(float|string $limit): array => $line('_bucket', ['le' => $limit]),
            [...$metric->buckets(), '+Inf'],
        );

        return new MetricFamilySamples([
            'name' => $metric->value,
            'type' => 'histogram',
            'help' => $metric->help(),
            'labelNames' => [],
            'samples' => [...$buckets, $line('_count'), $line('_sum')],
        ]);
    }
}
