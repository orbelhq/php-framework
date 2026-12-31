<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\ReceiptId;
use DateTimeImmutable;
use Orbel\Application\View;

final readonly class ReceiptView extends View
{
    public function __construct(public ReceiptId $id, public ?DateTimeImmutable $archivedAt) {}
}
