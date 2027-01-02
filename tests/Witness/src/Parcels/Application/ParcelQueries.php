<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Domain\ListOf;
use Witness\Parcels\Domain\ParcelId;

interface ParcelQueries
{
    public function getParcel(Caller $caller, ParcelId $parcelId): ParcelView;

    /** @return Page<ParcelView> */
    #[ListOf(ParcelView::class)]
    public function listParcels(Caller $caller, ListParcelsInput $input): Page;

    /** @return Page<ParcelView> */
    #[ListOf(ParcelView::class)]
    public function searchParcels(Caller $caller, SearchParcelsInput $input): Page;

    public function getCopy(Caller $caller, ParcelId $parcelId): ParcelView;

    public function countTwice(Caller $caller, CountParcelsInput $input): ParcelCountView;

    public function countTwiceRepeatably(Caller $caller, CountParcelsInput $input): ParcelCountView;

    public function getParcelThatChanges(Caller $caller, ParcelId $parcelId): ParcelView;

    public function readDuring(int $seconds): void;
}
