<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use Orbel\Observability\Export\ServiceResource;
use Orbel\Observability\Export\TraceExport;
use Orbel\Observability\Tracing\Tracer;
use RuntimeException;

/** What waits for the service that receives the traces of the program that runs the tests. */
final readonly class Traces
{
    public Tracer $tracer;

    private function __construct(public TraceExport $export)
    {
        $this->tracer = new Tracer($export);
    }

    public static function ofNothingYet(): self
    {
        apcu_clear_cache();

        return self::of(TraceExport::to('https://otlp.example.com:4318', new ServiceResource('shop')));
    }

    public static function of(TraceExport $export): self
    {
        return new self($export);
    }

    /** The next message. */
    public function sent(): SentTrace
    {
        $message = $this->export->next() ?? throw new RuntimeException('No trace waits.');
        $given = json_decode($message->body, associative: true, flags: JSON_THROW_ON_ERROR);
        $spans = array_reduce(
            ['resourceSpans', 0, 'scopeSpans', 0, 'spans'],
            static fn(array $part, int|string $key): array => (array) ($part[$key] ?? []),
            (array) $given,
        );

        $read = array_map(static fn(mixed $span): SentSpan => SentSpan::of((array) $span), $spans);

        return new SentTrace(array_values($read));
    }
}
