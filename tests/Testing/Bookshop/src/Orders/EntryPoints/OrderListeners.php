<?php

declare(strict_types=1);

use Bookshop\Orders\Application\CopyOrder;
use Bookshop\Orders\Application\SendReceipt;
use Orbel\Jobs\Listen;

Listen::to('OrderPlaced', SendReceipt::class)->timeout('1 second');
Listen::to('OrderCopied', CopyOrder::class);
