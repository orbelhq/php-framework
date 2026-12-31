<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\ReceiptId;
use Orbel\Application\Caller;

final readonly class SendReceipt
{
    public function __construct(private ReceiptGateway $receipts) {}

    public function run(Caller $caller, ReceiptId $receiptId): void
    {
        $this->receipts->send($receiptId);
    }
}
