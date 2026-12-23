<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Shop\Books;

use Orbel\Routing\Group;
use Orbel\Routing\Route;

final class BookRoutes
{
    /**
     * @return list<Route|Group>
     */
    public static function all(): array
    {
        return [
            Route::get('/books', [BookController::class, 'list'])
                ->summary('List the books')
                ->returns(BookResponse::class)
                ->mcp(),
            Route::post('/books', [BookController::class, 'create'])
                ->summary('Create a book')
                ->returns(BookResponse::class)
                ->mcp(),
            Route::group('/books/{id:int}')->routes([
                Route::get('', [BookController::class, 'show'])->summary('Show a book')->mcp(),
                Route::patch('', [BookController::class, 'update'])->summary('Change a book'),
                Route::delete('', [BookController::class, 'delete'])->summary('Delete a book'),
                Route::post('/publish', [BookController::class, 'publish'])->summary('Publish a book')->mcp(),
            ]),
        ];
    }
}
