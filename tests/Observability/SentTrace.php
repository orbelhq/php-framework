<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use RuntimeException;

final readonly class SentTrace
{
    /** @param list<SentSpan> $spans */
    public function __construct(public array $spans) {}

    /** @return list<string> */
    public function names(): array
    {
        return array_column($this->spans, 'name');
    }

    public function span(string $name): SentSpan
    {
        return array_find($this->spans, static fn(SentSpan $span): bool => $span->name === $name)
            ?? throw new RuntimeException("No span is named {$name}.");
    }
}
