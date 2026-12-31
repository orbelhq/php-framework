<?php

declare(strict_types=1);

namespace Orbel\Observability\Tracing;

/**
 * One part of a trace, with the names of OpenTelemetry: no parameter and no value (O22).
 *
 * @internal
 */
final readonly class Span
{
    private const int FAILED = 2;

    /**
     * @param int $start as `hrtime()` says it
     * @param int $end as `hrtime()` says it
     * @param array<string, int|string> $attributes `error.type` says that it failed
     */
    public function __construct(
        public TraceContext $context,
        private string $name,
        private SpanKind $kind,
        private int $start,
        private int $end,
        private array $attributes = [],
    ) {}

    public function holds(self $other): bool
    {
        return $this->start <= $other->start && $other->start < $this->end;
    }

    /** @param list<self> $steps one after the other */
    public function inItsStep(array $steps): self
    {
        $step = array_find($steps, fn(self $step): bool => $step->holds($this));

        return $step === null ? $this : clone($this, ['context' => $this->context->under($step->context)]);
    }

    /**
     * https://opentelemetry.io/docs/specs/otlp/#json-protobuf-encoding
     *
     * @param int $epoch the nanoseconds between 1970 and the zero of `hrtime()`
     * @return array<string, mixed>
     */
    public function fields(int $epoch): array
    {
        $isInside = $this->context->parent !== '';

        return [
            'traceId' => $this->context->id,
            'spanId' => $this->context->span,
            ...($isInside ? ['parentSpanId' => $this->context->parent] : []),
            'name' => $this->name,
            'kind' => $this->kind->value,
            'startTimeUnixNano' => (string) ($epoch + $this->start),
            'endTimeUnixNano' => (string) ($epoch + $this->end),
            'attributes' => self::attributes($this->attributes),
            ...(isset($this->attributes['error.type']) ? ['status' => ['code' => self::FAILED]] : []),
        ];
    }

    /**
     * @param array<string, int|string> $values
     * @return list<array<string, mixed>>
     */
    public static function attributes(array $values): array
    {
        $attributes = [];

        foreach ($values as $name => $value) {
            $type = is_int($value) ? 'intValue' : 'stringValue';
            $attributes[] = ['key' => $name, 'value' => [$type => (string) $value]];
        }

        return $attributes;
    }
}
