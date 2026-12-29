<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Witness\Parcels\Domain\Parcel;

final class ShownParcel
{
    public static function of(Parcel $parcel): ParcelView
    {
        return new ParcelView(
            id: $parcel->id,
            trackingNumber: $parcel->sending->trackingNumber,
            sender: $parcel->sending->sender,
            label: $parcel->label,
            priority: $parcel->handling->priority,
            grams: $parcel->handling->grams,
            status: $parcel->handling->status,
            insurance: $parcel->insurance,
            floor: $parcel->floor,
            lines: $parcel->lines,
            registeredAt: $parcel->sending->registeredAt,
            version: $parcel->version(),
        );
    }
}
