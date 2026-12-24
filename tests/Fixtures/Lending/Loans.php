<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Lending;

/**
 * The port of a domain: what its use cases ask of a storage.
 */
interface Loans
{
    public function borrower(int $book): string;
}
