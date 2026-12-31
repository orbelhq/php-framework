<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\ReceiptId;
use App\Receipts\Domain\ReceiptRepository;
use Orbel\Application\Caller;

final readonly class ArchiveReceipt
{
    public function __construct(private ReceiptRepository $receipts) {}

    public function run(Caller $caller, ReceiptId $receiptId): void
    {
        $receipt = $this->receipts->getAny($receiptId);
        $receipt->archive($caller->now);
        $this->receipts->save($receipt);
    }
}
