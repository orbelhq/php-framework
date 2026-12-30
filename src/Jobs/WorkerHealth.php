<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Closure;
use Orbel\Http\Message\Response;
use Orbel\Observability\Log;
use Orbel\Persistence\DatabaseError;

/**
 * Answers to who watches the worker (F22).
 *
 * @internal
 */
final readonly class WorkerHealth
{
    /**
     * @param string $address such as `127.0.0.1:9465`
     * @param Closure(): Response $ready says whether the project can work
     */
    public function __construct(public string $address, private Closure $ready, private JobMetrics $metrics) {}

    public function answer(string $path, WorkerGroup $group): Response
    {
        return match ($path) {
            '/health/live' => new Response($group->isAlive() ? 204 : 503),
            '/health/ready' => ($this->ready)(),
            '/metrics' => $this->numbers(),
            default => new Response(404),
        };
    }

    private function numbers(): Response
    {
        try {
            return new Response(200, $this->metrics->text(), [
                'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
            ]);
        } catch (DatabaseError $error) {
            Log::exception($error);

            return new Response(503);
        }
    }
}
