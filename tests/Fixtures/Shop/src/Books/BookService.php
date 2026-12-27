<?php

declare(strict_types=1);

namespace App\Books;

use Closure;
use DateTimeImmutable;
use Orbel\Data\Page;
use Orbel\Data\PageRequest;
use Orbel\Database\Database;
use Orbel\Domain\NotFoundException;
use Orbel\Domain\TakenException;

/**
 * Stores the books in plain SQL: the core knows no library that does.
 */
final readonly class BookService
{
    public function __construct(private Database $database) {}

    /**
     * @return Page<Book>
     */
    public function list(PageRequest $page, ListBooksParams $params): Page
    {
        $where = $params->status === null ? '' : ' WHERE status = ?';
        $values = $params->status === null ? [] : [$params->status->value];
        $order = ltrim($params->sort, '-') . (str_starts_with($params->sort, '-') ? ' DESC' : '');
        $rows = $this->database->select(
            sprintf('SELECT * FROM books%s ORDER BY %s LIMIT %d', $where, $order, $page->size)
                . ' OFFSET ' . $page->offset(),
            $values,
        );
        /** @var array{total: int} $count */
        $count = $this->database->select('SELECT COUNT(*) AS total FROM books' . $where, $values)[0];

        return new Page(array_map(Book::stored(...), $rows), $count['total'], $page);
    }

    public function find(int $id): Book
    {
        $row = $this->database->select('SELECT * FROM books WHERE id = ?', [$id])[0] ?? null;

        return $row === null
            ? throw new NotFoundException(sprintf('Nothing in books has the id %d.', $id))
            : Book::stored($row);
    }

    public function create(CreateBookParams $params): Book
    {
        return $this->database->transaction(function () use ($params): Book {
            $book = $this->unique(new Book()->change(self::fields($params)));
            $this->database->run(
                'INSERT INTO books (isbn, title, price, status, tags, published_at) VALUES (?, ?, ?, ?, ?, ?)',
                array_values($book->columns()),
            );

            return $this->find($this->database->lastId());
        });
    }

    /**
     * @param (Closure(Book): void)|null $check
     */
    public function update(int $id, UpdateBookParams $params, ?Closure $check = null): Book
    {
        return $this->write($id, static fn(Book $book): Book => $book->change(self::fields($params)), $check);
    }

    /**
     * @param (Closure(Book): void)|null $check
     */
    public function delete(int $id, ?Closure $check = null): void
    {
        $this->database->transaction(function () use ($id, $check): void {
            $this->held($id, $check);
            $this->database->run('DELETE FROM books WHERE id = ?', [$id]);
        });
    }

    public function publish(int $id): Book
    {
        return $this->write($id, static function (Book $book): void {
            $book->publish(new DateTimeImmutable('2026-12-23T12:00:00+02:00'));
        });
    }

    /**
     * @param Closure(Book): mixed $rule
     * @param (Closure(Book): void)|null $check
     */
    private function write(int $id, Closure $rule, ?Closure $check = null): Book
    {
        return $this->database->transaction(function () use ($id, $rule, $check): Book {
            $book = $this->held($id, $check);
            $rule($book);
            $this->database->run(
                'UPDATE books SET isbn = ?, title = ?, price = ?, status = ?, tags = ?, published_at = ? WHERE id = ?',
                [...array_values($this->unique($book)->columns()), $id],
            );

            return $this->find($id);
        });
    }

    /**
     * @param (Closure(Book): void)|null $check
     */
    private function held(int $id, ?Closure $check): Book
    {
        $lock = $this->database->driver() === 'sqlite' ? '' : ' FOR UPDATE';
        $this->database->select('SELECT id FROM books WHERE id = ?' . $lock, [$id]);
        $book = $this->find($id);

        if ($check !== null) {
            $check($book);
        }

        return $book;
    }

    /**
     * @return array{isbn?: string, title?: string, price?: float, tags?: list<string>}
     */
    private static function fields(CreateBookParams $params): array
    {
        /** @var array{isbn?: string, title?: string, price?: float, tags?: list<string>} */
        return iterator_to_array($params);
    }

    /**
     * @throws TakenException when another book has the number
     */
    private function unique(Book $book): Book
    {
        $sql = 'SELECT id FROM books WHERE isbn = ? AND id <> ?';

        return $this->database->select($sql, [$book->isbn, $book->id]) === []
            ? $book
            : throw new TakenException('isbn');
    }
}
