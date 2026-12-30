<?php

declare(strict_types=1);

namespace Orbel\Observability;

use Closure;

/**
 * Measures each step of one request. One step runs at a time, so that together they last as long as the request (Y12).
 *
 * @internal
 */
final class Steps
{
    private const int SLOW_IN_MILLISECONDS = 500;

    /** @var array<string, int> in nanoseconds, by step */
    private array $durations = [];

    private RequestStep $current = RequestStep::Route;

    private int $enteredAt;

    /** @param Closure(): int $nanoseconds a clock that never goes back */
    public function __construct(private readonly Closure $nanoseconds)
    {
        $this->enteredAt = $nanoseconds();
    }

    public static function start(): self
    {
        return new self(static fn(): int => hrtime(true));
    }

    /** It ends the step before. A step that comes back adds up its times. */
    public function enter(RequestStep $step): void
    {
        $this->record();
        $this->current = $step;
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
            $fields["orbel.step.{$step}_ms"] = self::inMilliseconds($duration);
        }

        return $fields;
    }

    private static function inMilliseconds(int $nanoseconds): float
    {
        return round($nanoseconds / 1e6, 1);
    }
}
