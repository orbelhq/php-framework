<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Shop\Books;

use DateTimeImmutable;
use Orbel\Data\Model;
use Orbel\Data\Unique;
use Orbel\Domain\RefusedException;

/**
 * What is stored of a book.
 */
#[Model]
final readonly class Book
{
    public int $id;

    #[Unique]
    public string $isbn;

    public string $title;

    public float $price;

    public BookStatus $status;

    /** @var list<string> */
    public array $tags;

    public ?DateTimeImmutable $published_at;

    /**
     * @return array{status: BookStatus, published_at: DateTimeImmutable}
     *
     * @throws RefusedException the second time
     */
    public function publishedAt(DateTimeImmutable $time): array
    {
        return $this->status === BookStatus::Draft
            ? ['status' => BookStatus::Published, 'published_at' => $time]
            : throw new RefusedException('The book is already published.');
    }
}
