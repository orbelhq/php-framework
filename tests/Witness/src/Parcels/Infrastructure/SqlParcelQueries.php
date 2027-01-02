<?php

declare(strict_types=1);

namespace Witness\Parcels\Infrastructure;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Persistence\Reads;
use Orbel\Persistence\Search;
use Override;
use Witness\Parcels\Application\CountParcelsInput;
use Witness\Parcels\Application\ListParcelsInput;
use Witness\Parcels\Application\ParcelCountView;
use Witness\Parcels\Application\ParcelQueries;
use Witness\Parcels\Application\ParcelView;
use Witness\Parcels\Application\SearchParcelsInput;
use Witness\Parcels\Domain\ParcelId;

final readonly class SqlParcelQueries implements ParcelQueries
{
    private const string PARCELS = 'SELECT id, sending_tracking_number AS tracking_number, sending_sender AS sender,'
        . ' label, label_search, handling_priority AS priority, handling_grams AS grams,'
        . ' handling_status AS status, insurance_amount, insurance_currency, floor,'
        . ' sending_registered_at AS registered_at, version FROM parcels';

    private const string MILLION = 'WITH digits AS (SELECT 0 AS digit UNION ALL SELECT 1 UNION ALL SELECT 2'
        . ' UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7'
        . ' UNION ALL SELECT 8 UNION ALL SELECT 9) SELECT COUNT(*) AS total FROM digits a CROSS JOIN digits b'
        . ' CROSS JOIN digits c CROSS JOIN digits d CROSS JOIN digits e CROSS JOIN digits f';

    public function __construct(private Reads $reads) {}

    #[Override]
    public function getParcel(Caller $caller, ParcelId $parcelId): ParcelView
    {
        return $this->reads->get(ParcelView::class, self::PARCELS . ' WHERE id = ?', $parcelId);
    }

    #[Override]
    public function listParcels(Caller $caller, ListParcelsInput $input): Page
    {
        $order = match ($input->sort) {
            'registeredAt' => ' ORDER BY registered_at',
            'priority' => ' ORDER BY priority',
            '-priority' => ' ORDER BY priority DESC',
            'trackingNumber' => ' ORDER BY tracking_number',
            'label' => ' ORDER BY label',
            default => ' ORDER BY registered_at DESC',
        };
        $sql = self::PARCELS . ' WHERE sending_sender = ? [AND handling_status = ?]' . $order;

        return $this->reads->page($input->page)->of(ParcelView::class, $sql, $input->sender, $input->status);
    }

    #[Override]
    public function searchParcels(Caller $caller, SearchParcelsInput $input): Page
    {
        $sql = self::PARCELS . ' WHERE sending_sender = ? [AND label_search LIKE ?] ORDER BY label_search';

        return $this->reads
            ->page($input->page)
            ->of(ParcelView::class, $sql, $input->sender, Search::contains($input->label));
    }

    #[Override]
    public function getCopy(Caller $caller, ParcelId $parcelId): ParcelView
    {
        return $this->getParcel($caller, $parcelId);
    }

    #[Override]
    public function countTwice(Caller $caller, CountParcelsInput $input): ParcelCountView
    {
        $first = $this->count($input->sender);
        sleep($input->seconds);

        return new ParcelCountView($first, $this->count($input->sender));
    }

    #[Override]
    public function countTwiceRepeatably(Caller $caller, CountParcelsInput $input): ParcelCountView
    {
        return $this->countTwice($caller, $input);
    }

    #[Override]
    public function getParcelThatChanges(Caller $caller, ParcelId $parcelId): ParcelView
    {
        $this->reads->rows('UPDATE parcels SET handling_grams = 999 WHERE id = ?', $parcelId);

        return $this->getParcel($caller, $parcelId);
    }

    #[Override]
    public function readDuring(int $seconds): void
    {
        $end = hrtime(true) + $seconds * 1_000_000_000;

        while (hrtime(true) < $end) {
            $this->reads->rows(self::MILLION);
        }
    }

    private function count(string $sender): int
    {
        return count($this->reads->rows('SELECT id FROM parcels WHERE sending_sender = ?', $sender));
    }
}
