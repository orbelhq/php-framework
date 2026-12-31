<?php

declare(strict_types=1);

namespace Payments\Transfers\Infrastructure;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Persistence\Reads;
use Override;
use Payments\Transfers\Application\TransferQueries;
use Payments\Transfers\Application\TransferView;
use Payments\Transfers\Domain\TransferId;

final readonly class SqlTransferQueries implements TransferQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getTransfer(Caller $caller, TransferId $transferId): TransferView
    {
        $sql = 'FROM transfers WHERE id = ? AND user_id = ?';

        return $this->reads->get(TransferView::class, $sql, $transferId, $caller->id);
    }

    #[Override]
    public function listTransfers(Caller $caller, PageRequest $page): Page
    {
        $sql = 'FROM transfers WHERE user_id = ? ORDER BY id';

        return $this->reads->page($page)->of(TransferView::class, $sql, $caller->id);
    }
}
