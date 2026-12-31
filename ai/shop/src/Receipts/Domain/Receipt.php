<?php

declare(strict_types=1);

namespace App\Receipts\Domain;

use App\Receipts\Domain\Errors\ReceiptTooRecent;
use App\Receipts\Domain\Events\ReceiptWritten;
use DateTimeImmutable;
use Orbel\Domain\AggregateRoot;

final class Receipt extends AggregateRoot
{
    private function __construct(
        public readonly ReceiptId $id,
        public readonly DateTimeImmutable $writtenAt,
        public private(set) ?DateTimeImmutable $archivedAt,
    ) {}

    public static function write(ReceiptId $id, DateTimeImmutable $now): self
    {
        $receipt = new self($id, $now, null);
        $receipt->record(new ReceiptWritten($id));

        return $receipt;
    }

    public static function oldBefore(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify('-1 year');
    }

    public function archive(DateTimeImmutable $now): void
    {
        ReceiptTooRecent::when($this->writtenAt > self::oldBefore($now));
        $this->archivedAt ??= $now;
    }
}
