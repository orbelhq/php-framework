<?php

declare(strict_types=1);

namespace Orbel\Http;

use Psr\Http\Message\UploadedFileInterface;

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

    public function string(string $key, string $default = ''): string
    {
        $value = $this->values[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->values[$key] ?? null;

        return is_int($value) ? $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->values[$key] ?? null;

        return is_bool($value) ? $value : $default;
    }

    /**
     * An uploaded file of a `multipart/form-data` request, validated with `file` or `image`.
     */
    public function file(string $key): ?UploadedFileInterface
    {
        $value = $this->values[$key] ?? null;

        return $value instanceof UploadedFileInterface ? $value : null;
    }
}
