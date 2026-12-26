<?php

declare(strict_types=1);

namespace App\Users;

final readonly class LookupController
{
    public function base(BaseLookup $lookup): void {} // want: BaseLookup leads to the tables

    public function plain(PlainLookup $lookup): void {}

    public function full(FullLookup $lookup): void {} // want: FullLookup leads to the tables

    public function asked(AskedLookup $lookup): void {} // want: AskedLookup leads to the tables

    public function kind(StoreKind $kind): void {} // want: StoreKind leads to the tables
}
