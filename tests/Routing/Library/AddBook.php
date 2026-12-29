<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\Caller;

final readonly class AddBook
{
    public function run(Caller $caller, BookInput $input): BookView
    {
        return new BookView(new BookId('b 1'), "{$input->title} on {$input->shelf?->value}", $caller->now);
    }
}
