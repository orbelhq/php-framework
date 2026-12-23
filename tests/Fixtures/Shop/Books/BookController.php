<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Shop\Books;

use Orbel\Data\Page;
use Orbel\Data\PageRequest;
use Orbel\Http\Created;
use Orbel\Http\Precondition;

final readonly class BookController
{
    public function __construct(private BookService $service) {}

    /**
     * @return Page<BookResponse>
     */
    public function list(PageRequest $page, ListBooksParams $params): Page
    {
        return $this->service->list($page, $params)->map(BookResponse::of(...));
    }

    public function show(int $id): BookResponse
    {
        return BookResponse::of($this->service->find($id));
    }

    public function create(CreateBookParams $params): Created
    {
        return new Created(BookResponse::of($this->service->create($params)));
    }

    public function update(int $id, UpdateBookParams $params, Precondition $condition): BookResponse
    {
        return BookResponse::of($this->service->update($id, $params, $condition->on(BookResponse::of(...))));
    }

    public function delete(int $id, Precondition $condition): void
    {
        $this->service->delete($id, $condition->on(BookResponse::of(...)));
    }

    public function publish(int $id): BookResponse
    {
        return BookResponse::of($this->service->publish($id));
    }
}
