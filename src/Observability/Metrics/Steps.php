<?php

declare(strict_types=1);

namespace Orbel\Observability\Metrics;

use Closure;

/**
 * Measures each step of one request, or of one start. One step runs at a time (Y12).
 *
 * @internal
 */
final class Steps
{
    private const int SLOW_IN_MILLISECONDS = 500;

    /** @var list<StepTime> one after the other */
    public private(set) array $times = [];

    private int $enteredAt;

    /** The address as its route writes it, once one is found: it stays when the request stops in the middle. */
    public private(set) string $route = '';

    /** @param Closure(): int $nanoseconds a clock that never goes back */
    public function __construct(
        private RequestStep|StartStep $current,
        private readonly Closure $nanoseconds,
    ) {
        $this->enteredAt = $nanoseconds();
    }

    /** @param int $waiting in nanoseconds, before a thread took this request */
    public static function ofARequest(int $waiting = 0): self
    {
        $steps = new self(RequestStep::Route, self::now(...));
        $arrival = $steps->enteredAt - $waiting;
        $steps->times[] = new StepTime(RequestStep::Queue->value, $arrival, $steps->enteredAt);

        return $steps;
    }

    public static function ofAStart(): self
    {
        return new self(StartStep::Logs, self::now(...));
    }

    public function nameRoute(string $route): void
    {
        $this->route = $route;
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
        $this->times[] = new StepTime($this->current->value, $this->enteredAt, $now);
        $this->enteredAt = $now;
    }

    public function milliseconds(): float
    {
        return self::inMilliseconds(array_sum($this->durations()));
    }

    public function seconds(): float
    {
        return array_sum($this->durations()) / 1e9;
    }

    public function addTo(Metrics $metrics): void
    {
        foreach ($this->durations() as $step => $duration) {
            $metrics->add(Metric::StepSeconds, [$this->route, $step], $duration / 1e9);
            $metrics->add(Metric::StepCount, [$this->route, $step]);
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

        foreach ($this->durations() as $step => $duration) {
            $fields["step.{$step}_ms"] = self::inMilliseconds($duration);
        }

        return $fields;
    }

    /** @return array<string, int> in nanoseconds, by step */
    private function durations(): array
    {
        $durations = [];

        foreach ($this->times as $time) {
            $durations[$time->step] = ($durations[$time->step] ?? 0) + $time->end - $time->start;
        }

        return $durations;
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
