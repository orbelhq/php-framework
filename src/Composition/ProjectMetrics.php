<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use Orbel\Composition\Discovery\ProjectNeeds;
use Orbel\Http\Client\Breaker;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Exchange\RequestMetrics;
use Orbel\Jobs\Events\EventMetrics;
use Orbel\Jobs\Queue\JobMetrics;
use Orbel\Observability\Logging\Level;
use Orbel\Observability\Metrics\Metric;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\MetricsPage;
use Orbel\Observability\Metrics\ProcessUsage;
use Orbel\Persistence\Connection\ThreadConnection;

/**
 * What Prometheus reads about a project.
 *
 * @internal
 */
final readonly class ProjectMetrics
{
    /** Prometheus leaves after 10 seconds, and would then lose the other numbers too. */
    private const int SECONDS_TO_LOOK = 2;

    public RequestMetrics $requests;

    public function __construct(private ProjectNeeds $needs, private ProjectDatabases $databases)
    {
        $this->requests = new RequestMetrics($databases->metrics);
    }

    public function answer(Request $request): OutgoingResponse
    {
        return match ($request->path) {
            '/metrics' => new OutgoingResponse(200, $this->ofTheServer()->text(), ['Content-Type' => Metrics::TYPE]),
            default => new OutgoingResponse(404),
        };
    }

    private function ofTheServer(): MetricsPage
    {
        $routes = array_column($this->needs->routes, 'path');

        return $this->page([posix_getpid()], fn() => $this->requests->announce($routes));
    }

    /** @param list<int> $processes */
    public function ofTheWorker(array $processes): MetricsPage
    {
        return $this->page($processes);
    }

    /**
     * @param list<int> $processes
     * @param Closure(Metrics): void $more
     */
    private function page(array $processes, Closure ...$more): MetricsPage
    {
        return new MetricsPage($this->databases->metrics, [
            ...array_values($more),
            $this->announce(...),
            $this->measureJobs(...),
            ThreadConnection::measure(...),
            new Breaker()->measure(...),
            new ProcessUsage($processes)->measure(...),
        ]);
    }

    /** Shows zero before the first time. APCu forgets everything when it is full, so each look says it again. */
    private function announce(): void
    {
        new EventMetrics($this->databases->metrics)->announce($this->needs->listeners->events());

        foreach (Level::cases() as $level) {
            $this->databases->metrics->add(Metric::LogLines, [$level->value], 0);
            $this->databases->metrics->add(Metric::LogDropped, [$level->value], 0);
        }
    }

    /** The threads of the API already have all the connections, so this one keeps none. */
    private function measureJobs(Metrics $metrics): void
    {
        if ($this->needs->jobs() === []) {
            JobMetrics::measureNothing($metrics);

            return;
        }

        $jobs = new JobMetrics($this->databases->reads, $this->databases->main->engine);

        try {
            $this->databases->reads->withStatementLimit(self::SECONDS_TO_LOOK, static fn() => $jobs->measure($metrics));
        } finally {
            $this->databases->reads->close();
        }
    }
}
