<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure;

use App\Receipts\Domain\Receipt;
use App\Receipts\Domain\ReceiptId;
use App\Receipts\Domain\ReceiptRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlReceiptRepository implements ReceiptRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function getAny(ReceiptId $id): Receipt
    {
        return $this->database->get(Receipt::class, 'FROM receipts WHERE id = ?', $id);
    }

    #[Override]
    public function save(Receipt $receipt): void
    {
        $this->database->save('receipts', $receipt);
    }
}
