<?php

declare(strict_types=1);

namespace Witness\Parcels\Infrastructure\Counting;

use Orbel\Persistence\Reads;
use Override;
use Witness\Parcels\Domain\ParcelCounts;

final readonly class SqlParcelCounts implements ParcelCounts
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function open(string $sender): int
    {
        $sql = "SELECT id FROM parcels WHERE sending_sender = ? AND handling_status = 'open'";

        return count($this->reads->rows($sql, $sender));
    }
}
