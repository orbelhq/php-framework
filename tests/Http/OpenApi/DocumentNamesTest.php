<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi;

use Closure;
use Orbel\Http\OpenApi\DocumentNames;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Security\NewSession;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\Routing\Library\RemoveBook;
use PHPUnit\Framework\TestCase;
use Witness\Parcels\Application\ParcelQueries;
use Witness\Parcels\Application\ParcelView;
use Witness\Parcels\Application\RegisterParcel;

final class DocumentNamesTest extends TestCase
{
    public function testPutsTheDomainBeforeTheNameOfAClass(): void
    {
        self::assertSame('ParcelsParcelView', DocumentNames::ofClass(ParcelView::class));
    }

    public function testGivesNoDomainToAClassOfTheCore(): void
    {
        self::assertSame('NewSession', DocumentNames::ofClass(NewSession::class));
    }

    public function testNamesAnOperationAfterItsAction(): void
    {
        $names = self::namesOf(static fn(): array => [
            Route::post('/v1/parcels', RegisterParcel::class),
            Route::get('/v1/parcels', ParcelQueries::class, 'listParcels'),
            Route::delete('/v1/books/{bookId}', RemoveBook::class),
        ]);

        self::assertSame(['parcelsRegisterParcel', 'parcelsListParcels', 'removeBook'], $names);
    }

    public function testGivesAnOperationNameOnlyOnce(): void
    {
        $names = self::namesOf(static fn(): array => [
            Route::get('/v1/loans', BookQueries::class, 'listLoans'),
            Route::get('/v1/old-loans', BookQueries::class, 'listLoans'),
        ]);

        self::assertSame(['listLoans', null], $names);
    }

    public function testGroupsTheAddressesByTheirFirstWord(): void
    {
        $file = static fn(): Route => Route::get('/v1/books/{bookId}', BookQueries::class, 'getBook');

        self::assertSame(['books'], array_map(DocumentNames::ofGroup(...), RouteCollector::in($file, 'Test')->routes));
    }

    /**
     * @param Closure(): list<Route> $file
     * @return list<?string>
     */
    private static function namesOf(Closure $file): array
    {
        return array_map(new DocumentNames()->ofOperation(...), RouteCollector::in($file, 'The test')->routes);
    }
}
