<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Events;

use App\Receipts\Domain\ReceiptId;

final readonly class ReceiptWritten
{
    public function __construct(public ReceiptId $receiptId) {}
}
