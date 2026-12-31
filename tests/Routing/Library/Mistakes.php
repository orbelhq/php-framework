<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Application\View;
use Orbel\Domain\FileId;
use Orbel\Domain\ListOf;
use Orbel\Security\NewSession;
use RuntimeException;

final readonly class Mistakes
{
    public function withoutCaller(BookId $bookId): void
    {
        $this->use($bookId);
    }

    public function loose(Caller $caller, string $title): void
    {
        $this->use($caller, $title);
    }

    public function opensASession(Caller $caller): NewSession
    {
        throw new RuntimeException($caller->now->format('Y'));
    }

    public function bookOrSession(Caller $caller): BookView|NewSession
    {
        throw new RuntimeException($caller->now->format('Y'));
    }

    public function bookOrLoan(Caller $caller): BookView|LoanView
    {
        throw new RuntimeException($caller->now->format('Y'));
    }

    public function bookOrText(Caller $caller): BookView|string
    {
        throw new RuntimeException($caller->now->format('Y'));
    }

    /** @return list<string> */
    public function list(Caller $caller): array
    {
        return [$caller->now->format('Y')];
    }

    /** @return Page<BookView> */
    public function unlisted(Caller $caller): Page
    {
        return new Page([], $caller->now->format('Y'));
    }

    /** @return Page<View> */
    #[ListOf(View::class)]
    public function anonymous(Caller $caller): Page
    {
        return new Page([], $caller->now->format('Y'));
    }

    public function pageInTheAddress(Caller $caller, BookId $bookId, ListBooksInput $input): void
    {
        $this->use($caller, $bookId, $input);
    }

    public function onlyTheAddress(Caller $caller, BookId $bookId, BookmarkInput $input): void
    {
        $this->use($caller, $bookId, $input);
    }

    public function limitInTheAddress(Caller $caller, BookId $bookId, PageRequest $page): void
    {
        $this->use($caller, $bookId, $page);
    }

    public function titleTwice(Caller $caller, string $title, BookInput $input): void
    {
        $this->use($caller, $title, $input);
    }

    public function cover(Caller $caller): FileId
    {
        return new FileId($caller->id);
    }

    public function coverOrNothing(Caller $caller): ?FileId
    {
        return $caller->id === '' ? null : new FileId($caller->id);
    }

    public function broken(Caller $caller): void
    {
        throw new RuntimeException($caller->now->format('Y'));
    }

    private function use(mixed ...$values): void {}
}
