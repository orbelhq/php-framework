<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use Orbel\Jobs\DeclaredJob;
use Orbel\Observability\Tracing\Span;
use Orbel\Observability\Tracing\SpanKind;
use Orbel\Observability\Tracing\TraceContext;
use Orbel\Observability\Tracing\Tracer;
use Throwable;

/**
 * Goes on with the trace of what caused a job (O10, O22).
 *
 * @internal
 */
final readonly class JobTrace
{
    /** @param array<string, int|string> $job what the logs say about it */
    private function __construct(
        private Tracer $tracer,
        private TraceContext $context,
        private string $action,
        private array $job,
        private int $start,
    ) {}

    public static function begin(Tracer $tracer, DeclaredJob $declared, Job $job): self
    {
        $context = TraceContext::from($job->trace);
        $tracer->begin($context);

        return new self($tracer, $context, $declared->name, JobLog::context($declared, $job), hrtime(true));
    }

    /** @return array<string, int|string> what each line that this job writes says about it */
    public function fields(): array
    {
        return [...$this->context->fields(), ...$this->job];
    }

    public function end(?Throwable $error): void
    {
        if (!$this->tracer->isRecording) {
            $this->tracer->forget();

            return;
        }

        $failure = $error === null ? [] : ['error.type' => JobLog::errorType($error)];

        $this->tracer->end(new Span(
            $this->context,
            $this->action,
            SpanKind::Consumer,
            $this->start,
            hrtime(true),
            [...$this->job, ...$failure],
        ));
    }
}
