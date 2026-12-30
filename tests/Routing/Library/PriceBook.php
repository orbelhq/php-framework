<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\Caller;

final readonly class PriceBook
{
    public function run(Caller $caller, PriceBookInput $input): BookView
    {
        return new BookView(new BookId('b1'), "{$input->price->label} on {$input->shelf->value}", $caller->now);
    }
}
