<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;

/**
 * Two values that a field accepts, as code, for the test of a resource: the same one twice when there is no other.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Samples
{
    /** Those of each format, type or type of element. */
    private const array VALUES = [
        'email' => ['first@example.com', 'second@example.com'],
        'uri' => ['https://example.com/first', 'https://example.com/second'],
        'uuid' => ['0b0e7c1e-52b1-4a50-9d0e-0c5d5c9f0a01', '0b0e7c1e-52b1-4a50-9d0e-0c5d5c9f0a02'],
        'date' => ['2026-01-01', '2026-01-02'],
        'date-time' => ['2026-01-01T00:00:00Z', '2026-01-02T00:00:00Z'],
        'string' => ['a', 'b'],
        'int' => [1, 2],
        'float' => [1.5, 2.5],
        'bool' => [true, false],
    ];

    /** The longest text or list that a test writes. */
    private const int LONGEST = 60;

    /** The largest integer up to which a float holds each of them exactly. */
    private const int LARGEST = 2 ** 53;

    public string $first;

    public string $second;

    /**
     * @throws InvalidArgumentException when no value fits the rules
     */
    public function __construct(private PropertySchema $schema)
    {
        $values = $schema->values === [] ? $this->values() : $schema->values;
        $first = array_shift($values) ?? throw new InvalidArgumentException('no example fits its rules');
        $this->first = self::code($first);
        $this->second = self::code($values[0] ?? $first);
    }

    /**
     * @return list<mixed>
     */
    private function values(): array
    {
        return self::VALUES[$this->schema->format] ?? match ($this->schema->type) {
            'string' => [$this->text('a'), $this->text('b')],
            'array' => $this->lists(),
            'bool' => [true, false],
            default => $this->numbers(),
        };
    }

    /**
     * The letter as many times as the bounds ask, 3 when they allow it.
     *
     * @throws InvalidArgumentException when it would not fit in a test
     */
    private function text(string $letter): string
    {
        $most = $this->schema->bound('max') ?? self::LONGEST;
        $length = (int) max($this->schema->bound('min') ?? 0, min($most, 3));

        return $length <= min($most, self::LONGEST)
            ? str_repeat($letter, $length)
            : throw new InvalidArgumentException('no short example fits its rules');
    }

    /**
     * As many elements as the bounds ask, one when they allow it.
     *
     * @return list<list<mixed>>
     *
     * @throws InvalidArgumentException when it would not fit in a test
     */
    private function lists(): array
    {
        $length = (int) max($this->schema->bound('min') ?? 0, min($this->schema->bound('max') ?? 1, 1));
        $list = static fn(mixed $element): array => array_fill(0, $length, $element);

        return $length <= 5
            ? array_map($list, self::VALUES[(string) $this->schema->element] ?? [])
            : throw new InvalidArgumentException('no short example fits its rules');
    }

    /**
     * Plain numbers, then those near the bounds, once within them.
     *
     * @return list<int|float>
     */
    private function numbers(): array
    {
        [$least, $most] = [$this->schema->bound('min') ?? -self::LARGEST, $this->schema->bound('max') ?? self::LARGEST];
        $first = self::whole(ceil($least));
        $whole = [1, 2, $first, $first + 1, self::whole(floor($most))];
        $numbers = $this->schema->type === 'int' ? $whole : [1.5, 2.5, (float) $least, (float) $most];
        $isAccepted = static fn(int|float $number): bool => $number >= $least && $number <= $most;

        return array_values(array_unique(array_filter($numbers, $isAccepted)));
    }

    /**
     * A bound as an integer, within those that a float holds exactly: a document may ask for `1e30`.
     */
    private static function whole(float $bound): int
    {
        return (int) max(-self::LARGEST, min(self::LARGEST, $bound));
    }

    private static function code(mixed $value): string
    {
        return is_array($value)
            ? sprintf('[%s]', implode(', ', array_map(PropertySchema::code(...), $value)))
            : PropertySchema::code($value);
    }
}
