<?php

declare(strict_types=1);

namespace Energy\Meters\Infrastructure;

use Energy\Meters\Application\ReadingQueries;
use Energy\Meters\Application\ReadingView;
use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlReadingQueries implements ReadingQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function listReadings(Caller $caller, PageRequest $page): Page
    {
        return $this->reads->page($page)->of(ReadingView::class, 'FROM readings ORDER BY id DESC');
    }
}
