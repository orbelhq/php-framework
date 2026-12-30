<?php

declare(strict_types=1);

use Bookshop\Orders\Application\ArchiveOrder;
use Bookshop\Orders\Application\OrderQueries;
use Orbel\Jobs\Schedule;

Schedule::every('1 day', ArchiveOrder::class)->each(OrderQueries::class, 'listOrdersToArchive');
