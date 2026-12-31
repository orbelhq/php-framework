<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\ReceiptId;
use Orbel\Application\Caller;
use Orbel\Domain\ListOf;

interface ReceiptQueries
{
    public function getReceipt(Caller $caller, ReceiptId $receiptId): ReceiptView;

    /** @return list<ReceiptId> */
    #[ListOf(ReceiptId::class)]
    public function listOldReceipts(Caller $caller): array;
}
