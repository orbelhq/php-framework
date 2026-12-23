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
    /** The last page that a client may ask for: a database would skip every row before a further one. */
    public const int MAX_NUMBER = 1_000_000_000;

    public const int DEFAULT_SIZE = 20;

    public const int MAX_SIZE = 100;

    /**
     * @throws InvalidArgumentException when the number is not between 1 and `MAX_NUMBER`, or the size not between 1
     *                                  and `MAX_SIZE`
     */
    public function __construct(public int $number = 1, public int $size = self::DEFAULT_SIZE)
    {
        $isAllowed = $size >= 1 && $size <= self::MAX_SIZE && $number >= 1 && $number <= self::MAX_NUMBER;

        if (!$isAllowed) {
            throw new InvalidArgumentException(sprintf(
                'Use page between 1 and %d and per_page between 1 and %d.',
                self::MAX_NUMBER,
                self::MAX_SIZE,
            ));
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
        return new self(self::integer($query['page'] ?? 1), self::integer($query['per_page'] ?? self::DEFAULT_SIZE));
    }

    public function offset(): int
    {
        return ($this->number - 1) * $this->size;
    }

    /**
     * The integer, or 0, which is no page, for a value that is none: `01` and `+1` are not `1`.
     */
    private static function integer(mixed $value): int
    {
        return is_int($value) || is_string($value) && (string) (int) $value === $value ? (int) $value : 0;
    }
}
