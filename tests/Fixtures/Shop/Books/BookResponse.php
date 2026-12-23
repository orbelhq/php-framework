<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Shop\Books;

use DateTimeImmutable;
use Orbel\Http\Response;
use Orbel\Validation\ListOf;

/**
 * @extends Response<Book>
 */
final class BookResponse extends Response
{
    public int $id;

    public string $isbn;

    public string $title;

    public float $price;

    public BookStatus $status;

    /** @var list<string> */
    #[ListOf('string')]
    public array $tags;

    public ?DateTimeImmutable $published_at;
}
