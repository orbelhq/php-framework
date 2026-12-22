<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Closure;

/**
 * Gives the values of a stored row the types that their rules ask for: a SQL column holds the boolean `true` as `1`,
 * a decimal as text and an array as JSON text. A JSON file already holds the types, which stay as they are, and so
 * does a value that is not of the type of its rule.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class StoredRow
{
    /** @var array<string, Closure(mixed): mixed> field => the conversion of its values */
    private array $casts;

    /**
     * @param array<string, string> $rules field => "required|string|max:80"
     */
    public function __construct(array $rules)
    {
        $this->casts = array_filter(array_map(self::cast(...), $rules));
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @return array<array-key, mixed>
     */
    public function typed(array $row): array
    {
        foreach (array_intersect_key($this->casts, $row) as $field => $cast) {
            $row[$field] = $cast($row[$field]);
        }

        return $row;
    }

    /**
     * The conversion of the type that the rules name, or null when they name none that SQL stores as another one.
     *
     * @return Closure(mixed): mixed|null
     */
    private static function cast(string $rules): ?Closure
    {
        $casts = [
            'boolean' => self::boolean(...),
            'integer' => self::integer(...),
            'numeric' => self::number(...),
            'array' => self::list(...),
        ];

        return array_find($casts, static fn(Closure $cast, string $name): bool => in_array(
            $name,
            explode('|', $rules),
            true,
        ));
    }

    private static function boolean(mixed $value): mixed
    {
        return in_array($value, [0, 1, '0', '1'], true) ? (bool) $value : $value;
    }

    private static function integer(mixed $value): mixed
    {
        return is_string($value) ? Formats::integer($value) ?? $value : $value;
    }

    private static function number(mixed $value): mixed
    {
        return is_string($value) && is_numeric($value) ? 0 + $value : $value;
    }

    private static function list(mixed $value): mixed
    {
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : $value;
    }
}
