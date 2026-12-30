<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use Closure;
use Orbel\Console\ActionRoute;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\AddDraft;
use PHPUnit\Framework\TestCase;

final class ActionRouteTest extends TestCase
{
    public function testIsTheOneThatNamesTheAction(): void
    {
        self::assertSame('/v1/books', self::routeOfAddBook(static function (): void {
            Route::post('/v1/drafts', AddDraft::class);
            Route::post('/v1/books', AddBook::class);
        }));
    }

    public function testIsTheStrictestOfSeveral(): void
    {
        self::assertSame('/v1/rare-books', self::routeOfAddBook(static function (): void {
            Route::post('/v1/books', AddBook::class);
            Route::post('/v1/rare-books', AddBook::class)->serializable();
        }));
    }

    public function testIsTheOneThatTheActionAnswersWhileAFeatureIsClosed(): void
    {
        self::assertSame('/v1/drafts', self::routeOfAddBook(
            static fn(): Route => Route::post('/v1/drafts', AddDraft::class)->feature('drafts', AddBook::class),
        ));
    }

    public function testIsNotTheOneOfAnotherMethod(): void
    {
        self::assertNull(self::routeOfAddBook(
            static fn(): Route => Route::get('/v1/books', AddBook::class, 'listBooks'),
        ));
    }

    /** @param Closure(): mixed $write */
    private static function routeOfAddBook(Closure $write): ?string
    {
        return ActionRoute::of(AddBook::class, RouteCollector::in($write, 'BookRoutes.php')->routes)?->path;
    }
}
