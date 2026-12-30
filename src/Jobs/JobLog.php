<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use Orbel\Domain\Error\DomainError;
use Orbel\Observability\ExceptionFields;
use Orbel\Observability\Level;
use Orbel\Observability\Log;
use Orbel\Observability\LogRecord;
use Orbel\Observability\TraceContext;
use Throwable;

/**
 * Says how each attempt ends.
 *
 * @internal
 */
final readonly class JobLog
{
    private int $start;

    public function __construct(private Attempt $attempt)
    {
        $this->start = hrtime(true);
    }

    /** @return array<string, int|string> what each line that this job writes says about it */
    public static function context(DeclaredJob $declared, Job $job): array
    {
        return [
            ...TraceContext::from($job->trace)->fields(),
            'job.id' => $job->id,
            'job.action' => $declared->name,
            'job.event' => $job->event,
            'job.attempt' => $job->attempt->number,
        ];
    }

    public function done(): void
    {
        Log::write(new LogRecord(Level::Info, 'job.done', 'A job is done', $this->duration()));
    }

    /** Only a failure that nobody planned is written as an exception (O4). */
    public function notDone(Throwable $error, NextAttempt $next): void
    {
        $isRefusal = $error instanceof DomainError;
        // The sentence of a refusal can quote a person: only its code is written.
        $fields = [...$this->duration(), 'error.type' => $isRefusal ? $error->errorCode() : $error::class];

        if ($next->countsAFailure && !$isRefusal) {
            $this->isNews($next) ? Log::exception($error) : Log::write(LogRecord::failure(ExceptionFields::of($error)));
        }

        Log::write(match (true) {
            $next->isSetAside() => new LogRecord(Level::Error, 'job.set_aside', 'A job waits for a person', $fields),
            $next->countsAFailure => new LogRecord(Level::Warn, 'job.failed', 'A job will be tried again', $fields),
            default => new LogRecord(Level::Info, 'job.postponed', 'A job will be done later', $fields),
        });
    }

    /** A person hears about the first failure of a job, then about the one after which it waits for them (O23). */
    private function isNews(NextAttempt $next): bool
    {
        return $this->attempt->failures === 0 || $next->isSetAside();
    }

    /** @return array<string, float> */
    private function duration(): array
    {
        return ['duration_ms' => round((hrtime(true) - $this->start) / 1_000_000, 1)];
    }
}
