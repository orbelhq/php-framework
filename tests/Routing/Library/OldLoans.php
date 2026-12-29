<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Action\Caller;
use Orbel\Action\Page;
use Orbel\Action\PageRequest;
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
