<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\Caller;

final readonly class MarkChapter
{
    public function run(Caller $caller, BookId $bookId, MarkChapterInput $input): BookView
    {
        $next = $input->bookmark?->chapter;

        return new BookView($bookId, "{$input->note} in {$input->chapter}, then {$next}", $caller->now);
    }
}
