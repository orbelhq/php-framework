<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\ReceiptId;

interface ReceiptGateway
{
    public function send(ReceiptId $receipt): void;
}
