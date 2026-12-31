<?php

declare(strict_types=1);

namespace Orbel\Observability\Metrics;

use Prometheus\CollectorRegistry;
use Prometheus\MetricFamilySamples;
use Prometheus\RenderTextFormat;
use Prometheus\Storage\APC;
use Prometheus\Storage\InMemory;

/** @internal */
final readonly class Metrics
{
    public const string TYPE = RenderTextFormat::MIME_TYPE . '; charset=utf-8';

    private CollectorRegistry $registry;

    private function __construct(APC|InMemory $storage)
    {
        $this->registry = new CollectorRegistry($storage, registerDefaultMetrics: false);
    }

    /** All the threads of a server add to the same numbers (O20). APCu is off in a terminal where one runs alone. */
    public static function ofTheProgram(): self
    {
        return new self(apcu_enabled() ? new APC('orbel-metrics') : new InMemory());
    }

    public static function empty(): self
    {
        return new self(new InMemory());
    }

    /** @param list<string> $labels in the order of `Metric::labels()` */
    public function add(Metric $metric, array $labels = [], float $amount = 1): void
    {
        $this->registry
            ->getOrRegisterCounter('', $metric->value, $metric->help(), $metric->labels())
            ->incBy($amount, $labels);
    }

    /** @param list<string> $labels in the order of `Metric::labels()` */
    public function set(Metric $metric, float $value, array $labels = []): void
    {
        $this->registry
            ->getOrRegisterGauge('', $metric->value, $metric->help(), $metric->labels())
            ->set($value, $labels);
    }

    /** @param list<string> $labels in the order of `Metric::labels()` */
    public function observe(Metric $metric, float $seconds, array $labels = []): void
    {
        $this->registry
            ->getOrRegisterHistogram('', $metric->value, $metric->help(), $metric->labels(), $metric->buckets())
            ->observe($seconds, $labels);
    }

    /** @return list<MetricFamilySamples> */
    public function samples(): array
    {
        return array_values($this->registry->getMetricFamilySamples());
    }
}
