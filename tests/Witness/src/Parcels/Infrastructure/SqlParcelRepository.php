<?php

declare(strict_types=1);

namespace Witness\Parcels\Infrastructure;

use Orbel\Persistence\Database;
use Override;
use Witness\Parcels\Domain\Parcel;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class SqlParcelRepository implements ParcelRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function get(ParcelId $id): Parcel
    {
        return $this->database->get(Parcel::class, 'FROM parcels WHERE id = ?', $id);
    }

    #[Override]
    public function save(Parcel $parcel): void
    {
        $this->database->save('parcels', $parcel, searchable: ['label']);
    }

    #[Override]
    public function remove(Parcel $parcel): void
    {
        $this->database->remove('parcels', $parcel);
    }
}
