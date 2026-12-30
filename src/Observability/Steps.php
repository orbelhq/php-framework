<?php

declare(strict_types=1);

namespace Orbel\Observability;

use Closure;

/**
 * Measures each step of one request, or of one start. One step runs at a time (Y12).
 *
 * @internal
 */
final class Steps
{
    private const int SLOW_IN_MILLISECONDS = 500;

    /** @var array<string, int> in nanoseconds, by step */
    private array $durations = [];

    private int $enteredAt;

    /** @param Closure(): int $nanoseconds a clock that never goes back */
    public function __construct(
        private RequestStep|StartStep $current,
        private readonly Closure $nanoseconds,
    ) {
        $this->enteredAt = $nanoseconds();
    }

    public static function ofARequest(): self
    {
        return new self(RequestStep::Route, self::now(...));
    }

    public static function ofAStart(): self
    {
        return new self(StartStep::Logs, self::now(...));
    }

    /** It ends the step before. A step that comes back adds up its times. */
    public function enter(RequestStep|StartStep $step): void
    {
        $this->record();
        $this->current = $step;
    }

    public function isIn(RequestStep $step): bool
    {
        return $this->current === $step;
    }

    /** Adds the time of this step until now. */
    public function record(): void
    {
        $now = ($this->nanoseconds)();
        $before = $this->durations[$this->current->value] ?? 0;
        $this->durations[$this->current->value] = $before + $now - $this->enteredAt;
        $this->enteredAt = $now;
    }

    public function milliseconds(): float
    {
        return self::inMilliseconds(array_sum($this->durations));
    }

    public function seconds(): float
    {
        return array_sum($this->durations) / 1e9;
    }

    public function addTo(Metrics $metrics, string $route): void
    {
        foreach ($this->durations as $step => $duration) {
            $metrics->add(Metric::StepSeconds, [$route, $step], $duration / 1e9);
            $metrics->add(Metric::StepCount, [$route, $step]);
        }
    }

    /** @return array<string, float> none when the request was fast */
    public function slowFields(): array
    {
        return $this->milliseconds() < self::SLOW_IN_MILLISECONDS ? [] : $this->fields();
    }

    /** @return array<string, float> */
    public function fields(): array
    {
        $fields = [];

        foreach ($this->durations as $step => $duration) {
            $fields["step.{$step}_ms"] = self::inMilliseconds($duration);
        }

        return $fields;
    }

    private static function now(): int
    {
        return hrtime(true);
    }

    private static function inMilliseconds(int $nanoseconds): float
    {
        return round($nanoseconds / 1e6, 1);
    }
}
