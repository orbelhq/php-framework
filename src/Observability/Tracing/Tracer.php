<?php

declare(strict_types=1);

namespace Orbel\Observability\Tracing;

use Orbel\Observability\Export\TraceExport;

/**
 * Collects the spans of the request, or of the job, that this program does now (O22).
 *
 * @internal
 */
final class Tracer
{
    /** An action that reads in a loop would fill the memory. */
    private const int MOST_SPANS = 1_000;

    private ?TraceContext $current = null;

    /** @var list<Span> */
    private array $inside = [];

    /** @param ?TraceExport $export null when nobody receives the traces: nothing is collected */
    public function __construct(private readonly ?TraceExport $export = null) {}

    /** Building a span costs time, also for a project that sends no trace. */
    public bool $isRecording {
        get => $this->export !== null && $this->current !== null;
    }

    public function begin(TraceContext $context): void
    {
        $this->current = $context;
        $this->inside = [];
    }

    /** @return ?TraceContext of a call that starts now, or null outside of a request and of a job */
    public function child(): ?TraceContext
    {
        return $this->isRecording ? $this->current?->recordedChild() : $this->current;
    }

    public function add(Span $span): void
    {
        if ($this->isRecording && count($this->inside) < self::MOST_SPANS) {
            $this->inside[] = $span;
        }
    }

    /**
     * @param Span $whole the request or the job
     * @param list<Span> $steps one after the other
     */
    public function end(Span $whole, array $steps = []): void
    {
        $inside = array_map(static fn(Span $span): Span => $span->inItsStep($steps), $this->inside);
        $this->export?->keep([$whole, ...$steps, ...$inside]);
        $this->forget();
    }

    /** For what nobody follows, such as a look at the health of the server. */
    public function forget(): void
    {
        $this->current = null;
        $this->inside = [];
    }
}
