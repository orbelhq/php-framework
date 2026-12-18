<?php

declare(strict_types=1);

namespace Orbel\Http;

/**
 * The validated input of a request: only the fields declared in the route rules.
 */
final readonly class Input
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(private array $values) {}

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }
}
