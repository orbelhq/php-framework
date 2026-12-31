<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use Closure;
use LogicException;
use Orbel\Routing\Route;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\Routing\Library\Mistakes;
use Orbel\Tests\Routing\Library\RemoveBook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ViewCheckTest extends TestCase
{
    #[DataProvider('wrongViews')]
    #[DataProvider('wrongVersions')]
    #[DataProvider('wrongFiles')]
    public function testRefusesAViewThatDoesNotKeepThePromiseOfItsRoute(string $rule, Closure $routes): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("({$rule})");

        new Site($routes);
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function wrongViews(): iterable
    {
        yield 'a page of things without an id' => [
            'E9',
            static fn(): Route => Route::get('/v1/books', Mistakes::class, 'anonymous'),
        ];
        yield 'a view that nobody receives' => [
            'H13',
            static fn(): Route => Route::post('/v1/books', AddBook::class, 204),
        ];
        yield 'a creation that shows no id' => [
            'E11',
            static fn(): Route => Route::post('/v1/books/{bookId}', RemoveBook::class, 201),
        ];
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function wrongVersions(): iterable
    {
        yield 'an unknown version' => [
            'E11',
            static fn(): Route => Route::post('/v1/books', AddBook::class, 201)->etag('edition'),
        ];
        yield 'a version that is not a number' => [
            'E11',
            static fn(): Route => Route::post('/v1/books', AddBook::class, 201)->etag('title'),
        ];
        yield 'a version that one of the views does not have' => [
            'E11',
            static fn(): Route => Route::get('/v1/books', Mistakes::class, 'bookOrLoan')->etag('version'),
        ];
        yield 'the version of a page' => [
            'E11',
            static fn(): Route => Route::get('/v1/loans', BookQueries::class, 'listLoans')->etag('version'),
        ];
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function wrongFiles(): iterable
    {
        yield 'a view in place of a file' => [
            'B9',
            static fn(): Route => Route::file('/v1/books/{bookId}/cover', Mistakes::class, 'broken'),
        ];
        yield 'a file in place of a view' => [
            'B9',
            static fn(): Route => Route::get('/v1/covers', Mistakes::class, 'cover'),
        ];
        yield 'a file that may be missing' => [
            'E9',
            static fn(): Route => Route::file('/v1/covers', Mistakes::class, 'coverOrNothing'),
        ];
        yield 'the version of a file' => [
            'E11',
            static fn(): Route => Route::file('/v1/covers', Mistakes::class, 'cover')->etag('version'),
        ];
    }
}
