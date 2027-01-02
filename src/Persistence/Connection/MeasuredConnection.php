<?php

declare(strict_types=1);

namespace Orbel\Persistence\Connection;

use Closure;
use Orbel\Observability\Metrics\Metric;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\StepTime;
use Orbel\Observability\Tracing\Span;
use Orbel\Observability\Tracing\SpanKind;
use Orbel\Observability\Tracing\Tracer;
use Orbel\Persistence\Engine\MigrationText;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\Result;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Statement\RunningStatement;
use Orbel\Persistence\Statement\SlowStatement;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Statement\StatementName;
use Override;
use Throwable;

/**
 * Tells how long the database takes for each statement (O18, O22, P19).
 *
 * @internal
 */
final class MeasuredConnection implements OpenConnection
{
    private ?RunningStatement $running = null;

    /** @param string $database such as `postgresql` */
    public function __construct(
        private readonly OpenConnection $server,
        private readonly string $database,
        private readonly Metrics $metrics,
        private readonly Tracer $tracer,
    ) {}

    #[Override]
    public function run(string $sql): void
    {
        $this->timed($sql, new MigrationText($sql)->beforeItsValues(), fn() => $this->server->run($sql));
    }

    #[Override]
    public function query(Statement $statement): Result
    {
        return $this->timed(
            $statement->sql,
            $statement->sql,
            fn(): Result => $this->server->query($statement),
        );
    }

    /** A program that is stopped ends no other way: PHP then runs no `finally`. */
    #[Override]
    public function stopWaiting(): void
    {
        $this->server->stopWaiting();
        $this->noteEnd('_OTHER');
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function timed(string $sql, string $shown, Closure $work): mixed
    {
        $this->running = new RunningStatement($sql, $shown, hrtime(true));
        $failure = '';

        try {
            return $work();
        } catch (Throwable $error) {
            $failure = $error instanceof SqlError ? $error->state : $error::class;

            throw $error;
        } finally {
            $this->noteEnd($failure);
        }
    }

    private function noteEnd(string $failure): void
    {
        $end = hrtime(true);
        $statement = $this->running;
        $this->running = null;

        if ($statement === null) {
            return;
        }

        $duration = $end - $statement->start;
        $name = StatementName::of($statement->sql);
        $this->metrics->observe(Metric::StatementDuration, $duration / 1e9, [$this->database, $name]);
        $this->trace(new StepTime($name, $statement->start, $end), $failure);
        SlowStatement::notice($statement->shown, $duration / 1e6);
    }

    /** https://opentelemetry.io/docs/specs/semconv/database/database-spans/ */
    private function trace(StepTime $time, string $failure): void
    {
        $context = $this->tracer->child();

        if ($context === null || !$this->tracer->isRecording) {
            return;
        }

        $result = $failure === '' ? [] : ['error.type' => $failure];
        $this->tracer->add(new Span($context, $time->step, SpanKind::Client, $time->start, $time->end, [
            'db.system.name' => $this->database,
            'db.operation.name' => $time->step,
            ...$result,
        ]));
    }
}
