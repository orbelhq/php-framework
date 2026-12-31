<?php

declare(strict_types=1);

namespace Payments\Transfers\Infrastructure;

use Orbel\Persistence\Database;
use Override;
use Payments\Transfers\Domain\Transfer;
use Payments\Transfers\Domain\TransferRepository;

final readonly class SqlTransferRepository implements TransferRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(Transfer $transfer): void
    {
        $this->database->save('transfers', $transfer);
    }
}
