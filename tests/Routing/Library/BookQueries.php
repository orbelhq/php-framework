<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Domain\ListOf;

final readonly class BookQueries
{
    public function getBook(Caller $caller, BookId $bookId, int $chapter): BookView
    {
        return new BookView($bookId, "Chapter {$chapter}", $caller->now, 7);
    }

    /** @return Page<BookView> */
    #[ListOf(BookView::class)]
    public function listBooks(Caller $caller, ListBooksInput $input): Page
    {
        $title = $input->isNew ? 'new' : 'old';

        $book = new BookView(new BookId((string) $input->page->limit), $title, $caller->now);

        return new Page([$book], $input->page->cursor . 'z');
    }

    /** @return Page<BookView> */
    #[ListOf(BookView::class)]
    public function listLoans(Caller $caller, PageRequest $page): Page
    {
        return new Page([new BookView(new BookId((string) $page->limit), 'lent', $caller->now)], null);
    }
}
