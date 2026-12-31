<?php

declare(strict_types=1);

namespace App\Tests\Receipts\Domain;

use App\Receipts\Domain\Errors\ReceiptTooRecent;
use App\Receipts\Domain\Receipt;
use App\Receipts\Domain\ReceiptId;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ReceiptTest extends TestCase
{
    public function testReceiptTooRecentAccepts(): void
    {
        $receipt = self::receipt();
        $receipt->archive(new DateTimeImmutable('2027-01-01 00:00:00'));
        self::assertNotNull($receipt->archivedAt);
    }

    public function testReceiptTooRecentRejects(): void
    {
        $this->expectException(ReceiptTooRecent::class);
        self::receipt()->archive(new DateTimeImmutable('2026-12-31 23:59:59'));
    }

    private static function receipt(): Receipt
    {
        return Receipt::write(new ReceiptId('1'), new DateTimeImmutable('2026-01-01 00:00:00'));
    }
}
