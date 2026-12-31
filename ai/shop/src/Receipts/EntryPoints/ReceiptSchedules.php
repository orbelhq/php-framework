<?php

declare(strict_types=1);

use App\Receipts\Application\ArchiveReceipt;
use App\Receipts\Application\ReceiptQueries;
use Orbel\Jobs\Schedule;

Schedule::daily('03:00', ArchiveReceipt::class)->each(ReceiptQueries::class, 'listOldReceipts');
