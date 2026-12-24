<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Lending;

/**
 * A use case, which knows the port alone.
 */
final readonly class FindBorrower
{
    public function __construct(private Loans $loans) {}

    public function execute(int $book): string
    {
        return $this->loans->borrower($book);
    }
}
