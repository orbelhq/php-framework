<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi;

use Orbel\Http\OpenApi\Document;
use Orbel\Http\OpenApi\Service;
use Orbel\Http\Webhooks\Webhook;
use Orbel\Routing\Route;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\Routing\Library\RemoveBook;
use PHPUnit\Framework\TestCase;
use Witness\Parcels\Application\ParcelQueries;
use Witness\Parcels\Application\RemoveParcel;

final class DocumentTest extends TestCase
{
    public function testDescribesTheService(): void
    {
        $document = Document::of([], new Service('shop', '1.4.0', 600, 20, acceptsIdempotencyKeys: true));

        self::assertStringStartsWith(
            '{"openapi":"3.1.0","info":{"title":"shop","version":"1.4.0"},"paths":{},'
            . '"components":{"schemas":{"Problem":',
            $document,
        );
        self::assertStringEndsWith('"securitySchemes":{}}}', $document);
    }

    public function testKeepsTheMethodsOfAnAddressTogether(): void
    {
        $document = WrittenDocument::of(static function (): void {
            Route::get('/v1/parcels/{parcelId}', ParcelQueries::class, 'getParcel')->public();
            Route::delete('/v1/parcels/{parcelId}', RemoveParcel::class)->public();
        });

        self::assertSame(['get', 'delete'], $document->namesAt('paths', '/v1/parcels/{parcelId}'));
    }

    public function testWritesOnceAnAddressWhosePartHasTwoNames(): void
    {
        $document = WrittenDocument::of(static function (): void {
            Route::get('/v1/parcels/{parcelId}', ParcelQueries::class, 'getParcel')->public();
            Route::delete('/v1/parcels/{bookId}', RemoveBook::class)->public();
        });

        $address = ['paths', '/v1/parcels/{parcelId}', 'delete', 'parameters', 0];
        self::assertSame(['/v1/parcels/{parcelId}'], $document->namesAt('paths'));
        self::assertSame('parcelId', $document->at(...$address, ...['name']));
    }

    public function testSaysWhoCanCall(): void
    {
        $document = WrittenDocument::of(static function (): void {
            Route::get('/v1/loans', BookQueries::class, 'listLoans');
        });

        self::assertSame([['session' => []]], $document->at('paths', '/v1/loans', 'get', 'security'));
        self::assertSame('bearer', $document->at('components', 'securitySchemes', 'session', 'scheme'));
    }

    public function testNamesAndGroupsAnAddress(): void
    {
        $document = WrittenDocument::of(static function (): void {
            Route::get('/v1/parcels/{parcelId}', ParcelQueries::class, 'getParcel')->public();
        });

        $address = ['paths', '/v1/parcels/{parcelId}', 'get'];
        self::assertSame('parcelsGetParcel', $document->at(...$address, ...['operationId']));
        self::assertSame(['parcels'], $document->at(...$address, ...['tags']));
        self::assertNull($document->at(...$address, ...['deprecated']));
        self::assertNull($document->at(...$address, ...['x-feature']));
    }

    public function testSaysThatAnAddressEndsOrIsHidden(): void
    {
        $document = WrittenDocument::of(static function (): void {
            Route::get('/v1/parcels/{parcelId}', ParcelQueries::class, 'getParcel')
                ->public()
                ->deprecated('2026-01-01', '2027-01-01', 'https://example.com/v2')
                ->feature('tracking');
        });

        $address = ['paths', '/v1/parcels/{parcelId}', 'get'];
        self::assertTrue($document->at(...$address, ...['deprecated']));
        self::assertSame('tracking', $document->at(...$address, ...['x-feature']));
    }

    public function testLeavesOutAReceivedWebhook(): void
    {
        $document = WrittenDocument::of(static function (): void {
            Webhook::receive('/v1/webhooks/cards', 'CARD_WEBHOOK_SECRET')->on('payment.succeeded', RemoveParcel::class);
        });

        self::assertSame([], $document->at('paths'));
    }
}
