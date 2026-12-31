<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;

/**
 * The service that each `RoundRobin` of the job in progress called, so that the next try calls the same one (B36). A
 * request has no other try.
 *
 * @internal
 */
final class ServiceChoices
{
    /** @var array<int, string> the class of the service, by the number of the call */
    private array $services = [];

    private int $number = 0;

    /** @var ?Closure(array<int, string>): void */
    private ?Closure $keep = null;

    /** @param Closure(string): int $countTurn adds one turn for a group of services, on all the servers together */
    public function __construct(private readonly JobCalls $calls, private readonly Closure $countTurn) {}

    /** @return int from 1 */
    public function nextTurn(string $group): int
    {
        return ($this->countTurn)($group);
    }

    /**
     * @template T
     * @param array<int, string> $services what an earlier try chose
     * @param Closure(array<int, string>): void $keep
     * @param Closure(): T $work
     * @return T
     */
    public function during(array $services, Closure $keep, Closure $work): mixed
    {
        [$this->services, $this->number, $this->keep] = [$services, 0, $keep];

        try {
            return $work();
        } finally {
            [$this->services, $this->keep] = [[], null];
        }
    }

    /** @return int the number of this call in the job */
    public function begin(): int
    {
        return ++$this->number;
    }

    /** @return string empty when nothing says that a service received this call already */
    public function serviceOf(int $call): string
    {
        return $this->services[$call] ?? '';
    }

    /**
     * @template T
     * @param Closure(): T $use
     * @return T
     */
    public function using(int $call, string $service, Closure $use): mixed
    {
        return $this->calls->part("{$call} {$service}", $use);
    }

    public function note(int $call, string $service): void
    {
        $this->change([$call => $service] + $this->services);
    }

    /** Every service refused, so the next try chooses again (B37). */
    public function forget(int $call): void
    {
        $this->change(array_diff_key($this->services, [$call => true]));
    }

    /** @param array<int, string> $services */
    private function change(array $services): void
    {
        if ($this->keep !== null) {
            ($this->keep)($services);
            $this->services = $services;
        }
    }
}
