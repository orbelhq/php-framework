<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Shop\Books;

use Closure;
use DateTimeImmutable;
use Orbel\Data\Page;
use Orbel\Data\PageRequest;
use Orbel\Data\Table;
use Orbel\Data\Tables;

final readonly class BookService
{
    /** @var Table<Book> */
    private Table $table;

    public function __construct(Tables $tables)
    {
        $this->table = $tables->of(Book::class);
    }

    /**
     * @return Page<Book>
     */
    public function list(PageRequest $page, ListBooksParams $params): Page
    {
        return $this->table->paginate($page, $params);
    }

    public function find(int $id): Book
    {
        return $this->table->find($id);
    }

    public function create(CreateBookParams $params): Book
    {
        return $this->table->create($params);
    }

    /**
     * @param (Closure(Book): void)|null $check
     */
    public function update(int $id, UpdateBookParams $params, ?Closure $check = null): Book
    {
        return $this->table->update($id, $params, $check);
    }

    /**
     * @param (Closure(Book): void)|null $check
     */
    public function delete(int $id, ?Closure $check = null): void
    {
        $this->table->delete($id, $check);
    }

    public function publish(int $id): Book
    {
        $now = new DateTimeImmutable('2026-12-23T12:00:00+02:00');

        return $this->table->change($id, static fn(Book $book): array => $book->publishedAt($now));
    }
}
