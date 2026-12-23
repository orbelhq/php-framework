<?php

declare(strict_types=1);

use Orbel\Data\Fake;
use Orbel\Data\Seeder;
use Orbel\Tests\Fixtures\Shop\Books\Book;
use Orbel\Tests\Fixtures\Shop\Books\BookService;
use Orbel\Tests\Fixtures\Shop\Books\CreateParams;

return static function (Seeder $seeder, BookService $books): void {
    $seeder->add('books', 3, static fn(Fake $fake, int $number): Book => $books->create(CreateParams::of([
        'isbn' => 'seed-' . $number,
        'title' => $fake->word(),
        'price' => $fake->number(5, 50),
    ])));
};
