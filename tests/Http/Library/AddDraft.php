<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Library;

use Orbel\Action\Caller;

final readonly class AddDraft
{
    public function run(Caller $caller, BookInput $input): BookView
    {
        return new BookView(new BookId('draft'), $input->title, $caller->now);
    }
}
