<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\Caller;

final readonly class RefuseBook
{
    public function run(Caller $caller): void
    {
        throw new BookNotWanted($caller->address);
    }
}
