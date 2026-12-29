<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Domain\ListOf;

final readonly class OldLoans
{
    /** @return Page<LoanView> */
    #[ListOf(LoanView::class)]
    public function run(Caller $caller, PageRequest $page): Page
    {
        return new Page([new LoanView(new BookId('old'), $caller->now)], $page->cursor);
    }
}
