<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Http\Client\Breaker;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Outcome;
use Orbel\Http\Server\RequestMetrics;
use Orbel\Jobs\EventMetrics;
use Orbel\Jobs\JobMetrics;
use Orbel\Observability\Level;
use Orbel\Observability\Metric;
use Orbel\Observability\Metrics;
use Orbel\Observability\MetricsPage;
use Orbel\Observability\ProcessUsage;
use Orbel\Persistence\ThreadConnection;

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

    public function answer(Request $request): Outcome
    {
        return new Outcome(match ($request->path) {
            '/metrics' => new OutgoingResponse(200, $this->ofTheServer()->text(), ['Content-Type' => Metrics::TYPE]),
            default => new OutgoingResponse(404),
        });
    }

    public function ofTheWorker(): MetricsPage
    {
        return new MetricsPage($this->databases->metrics, [$this->measureJobs(...)]);
    }

    private function ofTheServer(): MetricsPage
    {
        return new MetricsPage($this->databases->metrics, [
            $this->announce(...),
            $this->measureJobs(...),
            ThreadConnection::measure(...),
            new Breaker()->measure(...),
            new ProcessUsage([posix_getpid()])->measure(...),
        ]);
    }

    /** Shows zero before the first time. APCu forgets everything when it is full, so each look says it again. */
    private function announce(): void
    {
        $this->requests->announce(array_column($this->needs->routes, 'path'));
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
