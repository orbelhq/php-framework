<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

use Closure;
use Orbel\Config\MemoryLimit;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Observability\Log;
use Orbel\Persistence\Engine\Engine;

/**
 * Keeps the places of a worker at work: it replaces the one that dies, or that does not move any more.
 *
 * @internal
 */
final class WorkerGroup
{
    private const int PLACES = 4;

    /** A place that dies at once would keep the machine busy. */
    private const int SECONDS_BEFORE_ANOTHER_PLACE = 1;

    /** @var array<int, Place> by number */
    private array $places = [];

    /** @var array<int, int> the time of `hrtime()` when a place can open again, by number */
    private array $openings = [];

    /** The time of `hrtime()` when it is dead, unless a place moves before. */
    private int $aliveUntil = 0;

    private readonly int $id;

    /**
     * @param string $files how the names of the files of this worker begin
     * @param Closure(Heartbeat): void $work what a place does
     */
    public function __construct(
        private readonly string $files,
        private readonly int $mostPlaces,
        private readonly WorkerSignals $signals,
        private readonly Closure $work,
        private readonly int $secondsToStop = 25,
        private readonly int $secondsOfSilence = 60,
    ) {
        $this->id = posix_getpid();
    }

    /** Where jobs cannot write together, a second one would only wait, then fail. */
    public static function places(Engine $engine): int
    {
        return $engine->hasOneWriter() ? 1 : self::PLACES;
    }

    /**
     * It ends when the system asks, once the places did.
     *
     * @param Closure(): void $wait a short pause between two looks at the places
     */
    public function run(Closure $wait, MemoryLimit $memory): void
    {
        $this->signals->listen();
        $this->stayAlive();
        Log::info('sys_startup', 'The worker is ready', $memory->fields());

        while (!$this->signals->isStopping) {
            $this->openPlaces();
            $wait();
            $this->look();
        }

        $this->stop($wait);
        Log::info('sys_shutdown', 'The worker stops');
    }

    /** A place that dies is replaced, so its worker is dead only when none has moved for a while (F22). */
    public function isAlive(): bool
    {
        return hrtime(true) < $this->aliveUntil;
    }

    /** @return list<int> with the one that asks: an answer of the health check has its own process */
    public function processes(): array
    {
        $places = array_map(static fn(Place $place): int => $place->processId(), $this->places);

        return array_values(array_unique([$this->id, posix_getpid(), ...$places]));
    }

    private function stayAlive(): void
    {
        $this->aliveUntil = hrtime(true) + $this->secondsOfSilence * 1_000_000_000;
    }

    private function openPlaces(): void
    {
        for ($number = 1; $number <= $this->mostPlaces; ++$number) {
            if (!isset($this->places[$number]) && hrtime(true) >= ($this->openings[$number] ?? 0)) {
                $this->places[$number] = Place::open("{$this->files}-place-{$number}", $this->work);
            }
        }
    }

    private function look(): void
    {
        foreach ($this->places as $number => $place) {
            $place->look();

            if ($place->isReady && !$place->isLate()) {
                $this->stayAlive();
            }

            if ($place->isEmpty()) {
                unset($this->places[$number]);
                $this->openings[$number] = hrtime(true) + self::SECONDS_BEFORE_ANOTHER_PLACE * 1_000_000_000;
                $this->sayUnexpectedEnd();
            } elseif ($place->isLate()) {
                $place->kill();
            }
        }
    }

    private function sayUnexpectedEnd(): void
    {
        if (!$this->signals->isStopping) {
            Log::warn('sys_crash', 'A process of the worker is missing: another one takes its place');
        }
    }

    /** @param Closure(): void $wait */
    private function stop(Closure $wait): void
    {
        $end = hrtime(true) + $this->secondsToStop * 1_000_000_000;

        while ($this->places !== []) {
            foreach ($this->places as $place) {
                hrtime(true) > $end ? $place->kill() : $place->stop();
            }

            $wait();
            $this->look();
        }
    }
}
