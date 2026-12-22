<?php

declare(strict_types=1);

namespace Orbel\Domain;

use InvalidArgumentException;

/**
 * The page of a list to read: its number, from 1, and its size. A repository takes it, `paginate($page)`, and a
 * controller that asks for it by type gets that of the query, `?page=2&per_page=20`.
 */
final readonly class Page
{
    public const int DEFAULT_SIZE = 20;

    public const int MAX_SIZE = 100;

    public function __construct(public int $number = 1, public int $size = self::DEFAULT_SIZE)
    {
        if (!self::fits($number, $size)) {
            throw new InvalidArgumentException(sprintf('Use page >= 1 and per_page between 1 and %d.', self::MAX_SIZE));
        }
    }

    /**
     * The page that a query asks for, the first one of 20 records when it names none.
     *
     * @param array<array-key, mixed> $query such as `['page' => '2', 'per_page' => '20']`
     *
     * @throws InvalidArgumentException when a value is not a positive integer or per_page is above the maximum
     */
    public static function fromQuery(array $query): self
    {
        return new self(self::integer($query['page'] ?? 1), self::integer($query['per_page'] ?? self::DEFAULT_SIZE));
    }

    public function offset(): int
    {
        return ($this->number - 1) * $this->size;
    }

    /**
     * Whether the size is allowed and the offset of the page is an integer.
     */
    private static function fits(int $number, int $size): bool
    {
        return self::allowed($size) && $number >= 1 && $number <= intdiv(PHP_INT_MAX, $size);
    }

    private static function allowed(int $size): bool
    {
        return $size >= 1 && $size <= self::MAX_SIZE;
    }

    private static function integer(mixed $value): int
    {
        return is_int($value) ? $value : self::digits($value);
    }

    /**
     * The number the value writes in digits only, or 0.
     */
    private static function digits(mixed $value): int
    {
        return is_string($value) && ctype_digit($value) ? (int) $value : 0;
    }
}
