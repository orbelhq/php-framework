<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Exchange;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Observability\Metrics\Metric;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Observability\Metrics\Steps;

/**
 * Counts each request once it has its answer.
 *
 * @internal
 */
final readonly class RequestMetrics
{
    public const string OTHER = '_OTHER';

    /** Any other method has one label, because a caller can invent them without end (O19). */
    private const array METHODS = [
        'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'CONNECT', 'TRACE', 'QUERY',
    ];

    public function __construct(private Metrics $metrics) {}

    public function count(Request $request, OutgoingResponse $response, Steps $steps): void
    {
        $labels = [self::knownMethod($request->method), $steps->route, (string) $response->status];

        $this->metrics->observe(Metric::RequestDuration, $steps->seconds(), $labels);
        $steps->addTo($this->metrics);
    }

    public static function knownMethod(string $method): string
    {
        return in_array($method, self::METHODS, true) ? $method : self::OTHER;
    }

    /**
     * Shows zero for each step of each route, before its first request (O18).
     *
     * @param list<string> $routes
     */
    public function announce(array $routes): void
    {
        foreach ($routes as $route) {
            foreach (RequestStep::cases() as $step) {
                $this->metrics->add(Metric::StepSeconds, [$route, $step->value], 0);
                $this->metrics->add(Metric::StepCount, [$route, $step->value], 0);
            }
        }
    }
}
