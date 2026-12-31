<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\Receipt;
use App\Receipts\Domain\ReceiptId;
use App\Receipts\Domain\ReceiptRepository;
use Orbel\Application\Caller;

final readonly class WriteReceipt
{
    public function __construct(private ReceiptRepository $receipts) {}

    public function run(Caller $caller, ReceiptId $orderId): void
    {
        $this->receipts->save(Receipt::write($orderId, $caller->now));
    }
}
