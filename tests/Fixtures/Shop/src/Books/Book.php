<?php

declare(strict_types=1);

namespace App\Books;

use DateTimeImmutable;
use DateTimeZone;
use Orbel\Data\Model;
use Orbel\Domain\RefusedException;

/**
 * What is stored of a book.
 */
#[Model]
final class Book
{
    public private(set) int $id = 0;

    public private(set) string $isbn;

    public private(set) string $title;

    public private(set) float $price;

    public private(set) BookStatus $status = BookStatus::Draft;

    /** @var list<string> */
    public private(set) array $tags = [];

    public private(set) ?DateTimeImmutable $published_at = null;

    /**
     * @param array<string, mixed> $row
     */
    public static function stored(array $row): self
    {
        /** @var array{id: int, isbn: string, title: string, price: float|int, status: string} $row */
        $book = new self();
        $book->id = $row['id'];
        $book->isbn = $row['isbn'];
        $book->title = $row['title'];
        $book->price = (float) $row['price'];
        $book->status = BookStatus::from($row['status']);

        return $book->read($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function read(array $row): self
    {
        /** @var array{tags: string, published_at: string|null} $row */
        $time = $row['published_at'];
        /** @var list<string> $tags */
        $tags = json_decode($row['tags'], true, flags: JSON_THROW_ON_ERROR);
        $this->tags = $tags;
        $this->published_at = $time === null ? null : new DateTimeImmutable($time, new DateTimeZone('UTC'));

        return $this;
    }

    /**
     * Takes the fields given, and keeps the others.
     *
     * @param array{isbn?: string, title?: string, price?: float, tags?: list<string>} $fields
     */
    public function change(array $fields): self
    {
        $this->isbn = $fields['isbn'] ?? $this->isbn;
        $this->title = $fields['title'] ?? $this->title;
        $this->price = $fields['price'] ?? $this->price;
        $this->tags = $fields['tags'] ?? $this->tags;

        return $this;
    }

    /**
     * @throws RefusedException the second time
     */
    public function publish(DateTimeImmutable $time): void
    {
        if ($this->status === BookStatus::Published) {
            throw new RefusedException('The book is already published.');
        }

        $this->status = BookStatus::Published;
        $this->published_at = $time;
    }

    /**
     * @return array<string, string|float|null> the value of each column
     */
    public function columns(): array
    {
        return [
            'isbn' => $this->isbn,
            'title' => $this->title,
            'price' => $this->price,
            'status' => $this->status->value,
            'tags' => json_encode($this->tags, JSON_THROW_ON_ERROR),
            'published_at' => $this->published_at?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ];
    }
}
