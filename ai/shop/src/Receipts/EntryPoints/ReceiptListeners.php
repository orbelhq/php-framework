<?php

declare(strict_types=1);

use App\Receipts\Application\SendReceipt;
use App\Receipts\Application\WriteReceipt;
use Orbel\Jobs\Listen;

Listen::to('OrderPlaced', WriteReceipt::class);
Listen::to('ReceiptWritten', SendReceipt::class)->outsideTransaction();
