<?php

declare(strict_types=1);

namespace Orbel\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The page a list endpoint returns, read from `?page=2&per_page=20`.
 *
 * A controller asks for it by type: `public function index(Page $page)`.
 */
final readonly class Page
{
    public const int DEFAULT_SIZE = 20;

    public const int MAX_SIZE = 100;

    public function __construct(public int $number = 1, public int $size = self::DEFAULT_SIZE)
    {
        if ($size < 1 || $size > self::MAX_SIZE || $number < 1 || $number > intdiv(PHP_INT_MAX, $size)) {
            throw new HttpException(400, sprintf('Use page >= 1 and per_page between 1 and %d.', self::MAX_SIZE));
        }
    }

    /**
     * @throws HttpException when a value is not a positive integer or per_page is above the maximum
     */
    public static function fromRequest(ServerRequestInterface $request): self
    {
        $query = $request->getQueryParams();

        return new self(self::integer($query['page'] ?? 1), self::integer($query['per_page'] ?? self::DEFAULT_SIZE));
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
