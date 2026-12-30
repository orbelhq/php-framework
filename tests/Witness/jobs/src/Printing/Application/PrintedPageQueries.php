<?php

declare(strict_types=1);

namespace Printshop\Printing\Application;

use Orbel\Application\Caller;
use Printshop\Printing\Domain\PageId;

interface PrintedPageQueries
{
    public function getPage(Caller $caller, PageId $orderId): PrintedPageView;
}
