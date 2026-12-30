<?php

declare(strict_types=1);

namespace Energy\Meters\Application;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Domain\ListOf;

interface ReadingQueries
{
    /** @return Page<ReadingView> */
    #[ListOf(ReadingView::class)]
    public function listReadings(Caller $caller, PageRequest $page): Page;
}
