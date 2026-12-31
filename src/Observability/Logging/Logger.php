<?php

declare(strict_types=1);

namespace Orbel\Observability\Logging;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Orbel\Observability\Export\FailureExport;
use Orbel\Observability\Export\FailureReport;
use Orbel\Observability\Export\ServiceResource;
use Orbel\Observability\Metrics\Metric;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Tracing\TraceContext;

/** @internal */
final class Logger
{
    /** @var array<string, mixed> */
    private array $context = [];

    private readonly Metrics $metrics;

    public function __construct(
        private readonly Output $output,
        public readonly ServiceResource $service = new ServiceResource(),
        private readonly Level $lowest = Level::Info,
        public readonly HiddenFields $hidden = new HiddenFields(),
        private readonly ?FailureExport $failures = null,
    ) {
        $this->metrics = Metrics::ofTheProgram();
    }

    public function write(LogRecord $record): void
    {
        if (!$record->level->reaches($this->lowest)) {
            return;
        }

        $time = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $fields = $record->fields([...$this->service->fields(), ...$this->context]);

        $isKept = $this->output->write(JsonLine::of(['timestamp' => $time->format('Y-m-d\TH:i:s.v\Z')] + $fields));
        $this->metrics->add($isKept ? Metric::LogLines : Metric::LogDropped, [$record->level->value]);
    }

    /** Without SENTRY_DSN, the logs alone tell it (O23). */
    public function report(FailureReport $report): void
    {
        $this->failures?->keep($report->text($this->service, $this->context));
    }

    /**
     * @template T
     * @param array<string, mixed> $fields
     * @param Closure(): T $work
     * @return T
     */
    public function withContext(array $fields, Closure $work): mixed
    {
        $before = $this->context;
        $this->context = [...$before, ...$fields];

        try {
            return $work();
        } finally {
            $this->context = $before;
        }
    }

    /** @return string of the request that runs now, empty when there is none */
    public function traceparent(): string
    {
        ['trace_id' => $trace, 'span_id' => $span] = $this->context + ['trace_id' => '', 'span_id' => ''];

        return is_string($trace) && is_string($span) && $trace !== '' ? TraceContext::write($trace, $span) : '';
    }

    public function close(): void
    {
        $this->output->close();
    }
}
