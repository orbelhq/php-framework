<?php

declare(strict_types=1);

namespace App\Receipts\Domain;

interface ReceiptRepository
{
    public function getAny(ReceiptId $id): Receipt;

    public function save(Receipt $receipt): void;
}
