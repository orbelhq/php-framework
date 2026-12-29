<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use Closure;
use LogicException;
use Orbel\Routing\FeatureState;
use Orbel\Routing\Route;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\AddDraft;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\Routing\Library\Mistakes;
use Orbel\Tests\Routing\Library\OldLoans;
use Orbel\Tests\Routing\Library\RemoveBook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RouteCheckTest extends TestCase
{
    #[DataProvider('wrongAddresses')]
    #[DataProvider('wrongActions')]
    #[DataProvider('wrongHeaders')]
    #[DataProvider('wrongLimits')]
    #[DataProvider('wrongIsolations')]
    #[DataProvider('writesOutsideATransaction')]
    #[DataProvider('wrongFeatures')]
    public function testRefusesAWrongRouteAtTheStart(string $rule, Closure $routes): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("({$rule})");

        new Site($routes);
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function wrongAddresses(): iterable
    {
        yield 'a slash at the end' => ['H1', static fn(): Route => self::listLoans('/v1/loans/')];
        yield 'no version' => ['H1', static fn(): Route => self::listLoans('/loans')];
        yield 'a capital letter' => ['H1', static fn(): Route => self::listLoans('/v1/bookLoans')];
        yield 'a value twice' => ['H1', static fn(): Route => self::listLoans('/v1/loans/{id}/{id}')];
        yield 'no route' => ['E1', static fn(): bool => true];
        yield 'an address twice' => ['E1', static fn(): array => [
            self::listLoans('/v1/loans'),
            self::listLoans('/v1/loans'),
        ]];
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function wrongActions(): iterable
    {
        yield 'an unknown method' => ['E1', static fn(): Route => Route::post('/v1/loans', BookQueries::class)];
        yield 'a value that is not in the address' => ['E6', static fn(): Route => self::getBook('/v1/books/{bookId}')];
        yield 'a value that nobody receives' => ['E2', static fn(): Route => self::listLoans('/v1/loans/{loanId}')];
        yield 'values in another order' => ['E2', static fn(): Route => self::getBook('/v1/books/{chapter}/{bookId}')];
        yield 'no caller' => ['E6', static fn(): Route => Route::get('/v1/books', Mistakes::class, 'withoutCaller')];
        yield 'a loose text' => ['E6', static fn(): Route => Route::get('/v1/books', Mistakes::class, 'loose')];
        yield 'an array' => ['E9', static fn(): Route => Route::get('/v1/books', Mistakes::class, 'list')];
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
        yield 'an unknown page' => ['E9', static fn(): Route => Route::get('/v1/books', Mistakes::class, 'unlisted')];
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function wrongHeaders(): iterable
    {
        yield 'an unknown version' => ['E11', static fn(): Route => self::addBook()->etag('edition')];
        yield 'a version that is not a number' => ['E11', static fn(): Route => self::addBook()->etag('title')];
        yield 'the version of a page' => ['E11', static fn(): Route => self::listLoans('/v1/loans')->etag('version')];
        yield 'an unknown field' => ['E6', static fn(): Route => self::addBook()->header('X-Shop', 'shop')];
        yield 'a header for an action that receives nothing' => [
            'E6',
            static fn(): Route => Route::delete('/v1/books/{bookId}', RemoveBook::class)->header('X-Shop', 'shop'),
        ];
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function wrongLimits(): iterable
    {
        yield 'a page of one thing' => ['P22', static fn(): Route => self::addBook()->maxPageSize(50)];
        yield 'a page that is too long' => [
            'P22',
            static fn(): Route => self::listLoans('/v1/loans')->maxPageSize(1_001),
        ];
        yield 'a body that is too big' => ['P22', static fn(): Route => self::addBook()->maxBody('51 MB')];
        yield 'a size that is not clear' => ['P22', static fn(): Route => self::addBook()->maxBody('5MB')];
        yield 'a time that is too long' => ['P22', static fn(): Route => self::addBook()->timeout('6 minutes')];
        yield 'a success that is an error' => [
            'H13',
            static fn(): Route => Route::post('/v1/books', AddBook::class, 500),
        ];
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function wrongFeatures(): iterable
    {
        yield 'a feature with a wrong name' => ['E13', static fn(): Route => self::addBook()->feature('New Books')];
        yield 'a wrong header behind a closed feature' => [
            'E6',
            static fn(): Route => self::addBook()->feature('new-books')->header('X-Shop', 'shop'),
        ];
        yield 'an address twice behind closed features' => ['E1', static fn(): array => [
            self::addBook()->feature('new-books'),
            self::addBook()->feature('newer-books'),
        ]];
        yield 'a feature with two views' => [
            'E13',
            static fn(): Route => self::listLoans('/v1/loans')->feature('new-loans', OldLoans::class),
        ];
        yield 'a feature with two shapes' => [
            'E13',
            static fn(): Route => self::addBook()->feature('new-books', RemoveBook::class),
        ];
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function wrongIsolations(): iterable
    {
        yield 'a read that is serializable' => [
            'T14',
            static fn(): Route => Route::get('/v1/loans', BookQueries::class, 'listLoans')->serializable(),
        ];
        yield 'a write that sees one moment' => [
            'T14',
            static fn(): Route => Route::post('/v1/books', AddBook::class)->repeatableRead(),
        ];
        yield 'a write from the copy' => [
            'D13',
            static fn(): Route => Route::post('/v1/books', AddBook::class)->fromReplica(),
        ];
    }

    /** @return iterable<string, array{string, Closure(): mixed}> */
    public static function writesOutsideATransaction(): iterable
    {
        yield 'a correction outside a transaction' => [
            'T15',
            static fn(): Route => Route::patch('/v1/books/{bookId}', AddBook::class)->outsideTransaction(),
        ];
        yield 'a search outside a transaction' => [
            'T15',
            static fn(): Route => Route::search('/v1/books', BookQueries::class, 'listBooks')->outsideTransaction(),
        ];
        yield 'an isolation outside a transaction' => [
            'T14',
            static fn(): Route => Route::post('/v1/books', AddBook::class)->outsideTransaction()->serializable(),
        ];
    }

    public function testRefusesARouteOutOfItsFile(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(E1)');

        Route::get('/v1/loans', BookQueries::class, 'listLoans');
    }

    #[TestWith(['off', 404], 'on a server')]
    #[TestWith(['on', 201], 'on the machine of a developer')]
    public function testHidesAnAddressUntilItsFeatureIsOpen(string $state, int $status): void
    {
        $route = static fn(): Route => Route::post('/v1/books', AddBook::class, 201)->public()->feature('new-books');
        $site = new Site($route, TestDatabase::withCrates('sqlite:'), FeatureState::read($state));

        self::assertSame($status, $site->call('POST /v1/books', '{"title":"Dune"}')->response->status);
    }

    #[TestWith(['off', '/v1/books/draft'], 'on a server')]
    #[TestWith(['on', '/v1/books/b%201'], 'on the machine of a developer')]
    public function testLetsAnotherActionAnswerUntilAFeatureIsOpen(string $state, string $location): void
    {
        $route = static fn(): Route => Route::post('/v1/books', AddBook::class, 201)
            ->public()
            ->feature('new-books', AddDraft::class);
        $site = new Site($route, TestDatabase::withCrates('sqlite:'), FeatureState::read($state));

        $response = $site->call('POST /v1/books', '{"title":"Dune"}')->response;

        self::assertSame($location, $response->headers['Location'] ?? '');
    }

    public function testAcceptsAGestureThatAnswersNothing(): void
    {
        $route = static fn(): Route => Route::post('/v1/books/{bookId}/close', RemoveBook::class, 204)->public();

        self::assertSame(204, new Site($route)->call('POST /v1/books/b7/close', '{}')->response->status);
    }

    #[TestDox('Accepts a body of $size and a time of $duration')]
    #[TestWith(['1 KB', '1 second'])]
    #[TestWith(['50 MB', '5 minutes'])]
    public function testAcceptsTheEndsOfALimit(string $size, string $duration): void
    {
        $site = new Site(static fn(): Route => self::addBook()->maxBody($size)->timeout($duration));

        self::assertSame(201, $site->call('POST /v1/books', '{"title":"Dune"}')->response->status);
    }

    private static function addBook(): Route
    {
        return Route::post('/v1/books', AddBook::class, 201)->public();
    }

    private static function listLoans(string $path): Route
    {
        return Route::get($path, BookQueries::class, 'listLoans');
    }

    private static function getBook(string $path): Route
    {
        return Route::get($path, BookQueries::class, 'getBook');
    }
}
