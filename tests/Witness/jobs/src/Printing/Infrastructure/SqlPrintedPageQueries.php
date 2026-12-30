<?php

declare(strict_types=1);

namespace Printshop\Printing\Infrastructure;

use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Orbel\Persistence\Row;
use Override;
use Printshop\Printing\Application\PrintedPageQueries;
use Printshop\Printing\Application\PrintedPageView;
use Printshop\Printing\Domain\PageId;

final readonly class SqlPrintedPageQueries implements PrintedPageQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getPage(Caller $caller, PageId $orderId): PrintedPageView
    {
        $sql = 'SELECT text, caller_id FROM printed_texts WHERE page_id = ? ORDER BY place LIMIT 1000';
        $printed = $this->reads->rows($sql, $orderId);
        $texts = array_map(static fn(Row $row): string => $row->text('text'), $printed);

        return new PrintedPageView(implode(',', $texts), array_last($printed)?->text('caller_id') ?? '');
    }
}
