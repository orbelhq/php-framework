<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Witness\Parcels\Application\BreakParcel;
use Witness\Parcels\Application\CallCarrier;
use Witness\Parcels\Application\CallCarrierInside;
use Witness\Parcels\Application\CloseParcel;
use Witness\Parcels\Application\CloseParcelSerializably;
use Witness\Parcels\Application\CorrectParcel;
use Witness\Parcels\Application\ExhaustMemory;
use Witness\Parcels\Application\PairParcels;
use Witness\Parcels\Application\ParcelQueries;
use Witness\Parcels\Application\RegisterParcel;
use Witness\Parcels\Application\RemoveParcel;
use Witness\Parcels\Application\RepackParcel;
use Witness\Parcels\Application\StoreInTimedUnit;
use Witness\Parcels\Application\StoreInUnit;
use Witness\Parcels\Application\StoreInUnitInside;
use Witness\Parcels\Application\WeighParcel;

Route::post('/v1/parcels', RegisterParcel::class, 201)->public()->etag('version');
Route::get('/v1/parcels', ParcelQueries::class, 'listParcels')->public();
Route::search('/v1/parcels', ParcelQueries::class, 'searchParcels')->public();
Route::get('/v1/parcels/{parcelId}', ParcelQueries::class, 'getParcel')->public()->etag('version');
Route::patch('/v1/parcels/{parcelId}', CorrectParcel::class)->public()->etag('version');
Route::delete('/v1/parcels/{parcelId}', RemoveParcel::class)->public();
Route::post('/v1/parcels/{parcelId}/weighings', WeighParcel::class)->public()->etag('version');
Route::post('/v1/parcels/{parcelId}/timed-weighings', WeighParcel::class)
    ->public()
    ->etag('version')
    ->timeout('5 seconds');
Route::post('/v1/parcels/{parcelId}/repack', RepackParcel::class)->public()->etag('version');
Route::post('/v1/parcels/{parcelId}/closings', CloseParcel::class)->public()->etag('version');
Route::post('/v1/parcels/{parcelId}/breakages', BreakParcel::class, 204)->public();
Route::post('/v1/parcels/{parcelId}/memory-exhaustions', ExhaustMemory::class, 204)->public();
Route::post('/v1/parcels/{parcelId}/pairs', PairParcels::class, 204)->public();
Route::get('/v1/parcels/{parcelId}/changing-reads', ParcelQueries::class, 'getParcelThatChanges')
    ->public()
    ->etag('version');
Route::get('/v1/parcels/{parcelId}/changing-copies', ParcelQueries::class, 'getParcelThatChanges')
    ->public()
    ->fromReplica();
Route::get('/v1/parcels/{parcelId}/copies', ParcelQueries::class, 'getCopy')->public()->fromReplica()->etag('version');
Route::get('/v1/parcel-counts', ParcelQueries::class, 'countTwice')->public();
Route::get('/v1/repeatable-parcel-counts', ParcelQueries::class, 'countTwiceRepeatably')->public()->repeatableRead();
Route::post('/v1/parcels/{parcelId}/serializable-closings', CloseParcelSerializably::class, 204)
    ->public()
    ->serializable();
Route::post('/v1/parcels/{parcelId}/units', StoreInUnit::class, 204)->public()->outsideTransaction();
Route::post('/v1/parcels/{parcelId}/timed-units', StoreInTimedUnit::class)
    ->public()
    ->outsideTransaction()
    ->timeout('5 seconds');
Route::post('/v1/parcels/{parcelId}/long-timed-units', StoreInTimedUnit::class)
    ->public()
    ->outsideTransaction()
    ->timeout('40 seconds');
Route::post('/v1/parcels/{parcelId}/units-inside', StoreInUnitInside::class, 204)->public();
Route::post('/v1/parcels/{parcelId}/calls', CallCarrier::class, 204)->public()->outsideTransaction();
Route::post('/v1/parcels/{parcelId}/calls-inside', CallCarrierInside::class, 204)->public();
