<?php

declare(strict_types=1);

use App\Books\Book;
use App\Books\BookService;
use App\Books\CreateBookParams;
use Orbel\Data\Fake;
use Orbel\Data\Seeder;

return static function (Seeder $seeder, BookService $books): void {
    $seeder->add('books', 3, static fn(Fake $fake, int $number): Book => $books->create(CreateBookParams::of([
        'isbn' => 'seed-' . $number,
        'title' => $fake->word(),
        'price' => $fake->number(5, 50),
    ])));
};
