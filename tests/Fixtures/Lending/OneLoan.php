<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Lending;

use Override;

/**
 * An adapter whose table is a value.
 */
final readonly class OneLoan implements Loans
{
    #[Override]
    public function borrower(int $book): string
    {
        return sprintf('The borrower of %d', $book);
    }
}
