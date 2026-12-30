<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;

/**
 * Numbers the calls of the job that runs, so that a service recognizes the ones of an earlier try (V6).
 *
 * @internal
 */
final class JobCalls
{
    private string $job = '';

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

    /** @param string $service such as `api.example.com:443` */
    public function numbered(HttpRequest $request, string $service): HttpRequest
    {
        if (!$this->isInAJob || $request->canBeRepeated()) {
            return $request;
        }

        $count = $this->counts[$service] = ($this->counts[$service] ?? 0) + 1;

        return $request->withHeaders(['Idempotency-Key' => hash('xxh128', "{$this->job} {$service} {$count}")]);
    }
}
