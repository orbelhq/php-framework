<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure;

use App\Receipts\Application\ReceiptQueries;
use App\Receipts\Application\ReceiptView;
use App\Receipts\Domain\Receipt;
use App\Receipts\Domain\ReceiptId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlReceiptQueries implements ReceiptQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getReceipt(Caller $caller, ReceiptId $receiptId): ReceiptView
    {
        return $this->reads->get(ReceiptView::class, 'FROM receipts WHERE id = ?', $receiptId);
    }

    #[Override]
    public function listOldReceipts(Caller $caller): array
    {
        $sql = 'FROM receipts WHERE archived_at IS NULL AND written_at <= ?';

        return $this->reads->ids(ReceiptId::class, $sql, Receipt::oldBefore($caller->now));
    }
}
