<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;

/**
 * Follows the calls of a job: a service recognizes the ones of an earlier try by their numbers (V6).
 *
 * @internal
 */
final class JobCalls
{
    private string $job = '';

    private string $part = '';

    /** @var array<string, int> by service: the order of the services does not change a number */
    private array $counts = [];

    public bool $isInAJob {
        get => $this->job !== '';
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function during(string $job, Closure $work): mixed
    {
        $this->job = $job;
        $this->counts = [];

        try {
            return $work();
        } finally {
            $this->job = '';
        }
    }

    /**
     * The calls of this part have their own numbers, even when another part calls the same service.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function part(string $name, Closure $work): mixed
    {
        $this->part = "{$name} ";

        try {
            return $work();
        } finally {
            $this->part = '';
        }
    }

    /** @param string $service such as `api.example.com:443` */
    public function numbered(HttpRequest $request, string $service): HttpRequest
    {
        if (!$this->isInAJob || $request->canBeRepeated()) {
            return $request;
        }

        return $request->withHeaders(['Idempotency-Key' => $this->number($service)]);
    }

    /** @return string the same one at each try of the job, and another one at each call */
    public function number(string $service): string
    {
        $service = $this->part . $service;
        $count = $this->counts[$service] = ($this->counts[$service] ?? 0) + 1;

        return hash('xxh128', "{$this->job} {$service} {$count}");
    }
}
