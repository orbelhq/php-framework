<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use Orbel\Observability\Metrics\StepTime;

/** A span as who receives it reads it. */
final readonly class SentSpan
{
    /** @param array<string, string> $attributes */
    private function __construct(
        public string $name,
        public string $id,
        public string $parent,
        public int $kind,
        public StepTime $time,
        public array $attributes,
        public bool $hasFailed,
    ) {}

    /** @param array<mixed> $given */
    public static function of(array $given): self
    {
        return new self(
            self::text($given, 'name'),
            self::text($given, 'spanId'),
            self::text($given, 'parentSpanId'),
            (int) self::text($given, 'kind'),
            new StepTime(
                self::text($given, 'name'),
                (int) self::text($given, 'startTimeUnixNano'),
                (int) self::text($given, 'endTimeUnixNano'),
            ),
            self::attributes((array) ($given['attributes'] ?? [])),
            ($given['status'] ?? []) === ['code' => 2],
        );
    }

    /** @param array<mixed> $given */
    private static function text(array $given, string $name): string
    {
        $value = $given[$name] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param array<mixed> $given
     * @return array<string, string>
     */
    private static function attributes(array $given): array
    {
        $attributes = [];

        foreach ($given as $one) {
            $value = array_values((array) (((array) $one)['value'] ?? []))[0] ?? '';
            $attributes[self::text((array) $one, 'key')] = is_scalar($value) ? (string) $value : '';
        }

        return $attributes;
    }
}
