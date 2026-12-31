<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;

/**
 * What a job already did with the services, so that its next try goes on from there (B32, B36). A request has no other
 * try.
 *
 * @internal
 */
final class ServiceChoices
{
    private const string DONE = 'done';

    /** @var array<string> the class of the service by the number of the call, and the parts already done by name */
    private array $services = [];

    private int $number = 0;

    /** @var ?Closure(array<string>): void */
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
     * @param array<string> $services what an earlier try chose
     * @param Closure(array<string>): void $keep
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

    /**
     * Does nothing when an earlier try of the job already did this part.
     *
     * @param Closure(): void $use
     */
    public function once(string $part, Closure $use): void
    {
        if (!isset($this->services[$part])) {
            $this->calls->part($part, $use);
            $this->change([$part => self::DONE] + $this->services);
        }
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

    /** @param array<string> $services */
    private function change(array $services): void
    {
        if ($this->keep !== null) {
            ($this->keep)($services);
            $this->services = $services;
        }
    }
}
