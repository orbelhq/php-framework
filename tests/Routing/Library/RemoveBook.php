<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use LogicException;
use Orbel\Application\Caller;

final readonly class RemoveBook
{
    public function run(Caller $caller, BookId $bookId): void
    {
        if ($bookId->value === '') {
            throw new LogicException('An address always has a value.');
        }
    }
}
