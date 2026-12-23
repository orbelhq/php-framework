<?php

declare(strict_types=1);

namespace Orbel\Data;

use InvalidArgumentException;

/**
 * The page of a list to read: its number, from 1, and its size. A controller that names it by its type gets the one
 * of the query, `?page=2&per_page=20`, and gives it to its service: `public function list(PageRequest $page)`.
 */
final readonly class PageRequest
{
    public const int DEFAULT_SIZE = 20;

    public const int MAX_SIZE = 100;

    /**
     * @throws InvalidArgumentException when the number is not from 1, or the size not between 1 and `MAX_SIZE`
     */
    public function __construct(public int $number = 1, public int $size = self::DEFAULT_SIZE)
    {
        $isAllowed = $size >= 1 && $size <= self::MAX_SIZE && $number >= 1 && $number <= intdiv(PHP_INT_MAX, $size);

        if (!$isAllowed) {
            throw new InvalidArgumentException(sprintf('Use page >= 1 and per_page between 1 and %d.', self::MAX_SIZE));
        }
    }

    /**
     * The page that a query asks for: the first one, of 20 rows, when it names none.
     *
     * @param array<array-key, mixed> $query such as `['page' => '2', 'per_page' => '20']`
     *
     * @throws InvalidArgumentException when a value is not a positive integer, or the page is out of the limits
     */
    public static function of(array $query): self
    {
        $given = array_filter($query, static fn(mixed $value): bool => $value !== '');

        return new self(self::integer($given['page'] ?? 1), self::integer($given['per_page'] ?? self::DEFAULT_SIZE));
    }

    public function offset(): int
    {
        return ($this->number - 1) * $this->size;
    }

    private static function integer(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) ? (int) $value : 0;
    }
}
