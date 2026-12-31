<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;

/**
 * Notes how a service answers, for the metrics and for the next calls (B24, B26).
 *
 * @internal
 */
final readonly class WatchedService
{
    /** @param string $service such as `api.example.com:443` */
    public function __construct(
        private Breaker $breaker,
        private CallMetrics $metrics,
        private string $service,
        private HttpRequest $request,
    ) {}

    public function letThrough(): void
    {
        $this->breaker->letThrough($this->paused(), $this->service);
    }

    public function isPaused(): bool
    {
        return $this->breaker->isOpen($this->paused());
    }

    /**
     * @template T
     * @param Closure(): T $step
     * @return T
     */
    public function around(Closure $step): mixed
    {
        $start = hrtime(true);

        try {
            return $step();
        } catch (ServiceFailed|ServiceUnavailable $error) {
            $this->note($start, $error->response);

            throw $error;
        }
    }

    /** @param int $start as `hrtime()` says it */
    public function note(int $start, ?HttpResponse $response): void
    {
        $this->metrics->observe($this->request->options->isToSubscriber ? null : $this->service, $start, $response);

        $response !== null && $response->status < 500
            ? $this->breaker->noteAnswer($this->paused())
            : $this->breaker->noteFailure($this->paused());
    }

    /** @return string what stops together: a service, or one address of a machine that several subscribers share */
    private function paused(): string
    {
        return $this->request->options->isToSubscriber
            ? "{$this->service} " . hash('xxh128', $this->request->url)
            : $this->service;
    }
}
