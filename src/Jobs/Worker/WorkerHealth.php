<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

use Closure;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\MetricsPage;

/**
 * Answers to who watches the worker (F22).
 *
 * @internal
 */
final readonly class WorkerHealth
{
    /**
     * @param string $address such as `127.0.0.1:9465`
     * @param Closure(): OutgoingResponse $ready says whether the project can work
     * @param Closure(list<int>): MetricsPage $metrics receives the processes of the worker
     */
    public function __construct(public string $address, private Closure $ready, private Closure $metrics) {}

    public function answer(string $path, WorkerGroup $group): OutgoingResponse
    {
        return match ($path) {
            '/health/live' => new OutgoingResponse($group->isAlive() ? 204 : 503),
            '/health/ready' => ($this->ready)(),
            '/metrics' => new OutgoingResponse(
                200,
                ($this->metrics)($group->processes())->text(),
                ['Content-Type' => Metrics::TYPE],
            ),
            default => new OutgoingResponse(404),
        };
    }
}
