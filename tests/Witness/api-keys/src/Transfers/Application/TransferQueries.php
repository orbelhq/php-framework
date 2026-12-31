<?php

declare(strict_types=1);

namespace Payments\Transfers\Application;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Domain\ListOf;
use Payments\Transfers\Domain\TransferId;

interface TransferQueries
{
    public function getTransfer(Caller $caller, TransferId $transferId): TransferView;

    /** @return Page<TransferView> */
    #[ListOf(TransferView::class)]
    public function listTransfers(Caller $caller, PageRequest $page): Page;
}
