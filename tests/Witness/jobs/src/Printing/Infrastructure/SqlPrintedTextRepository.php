<?php

declare(strict_types=1);

namespace Printshop\Printing\Infrastructure;

use Orbel\Persistence\Database;
use Orbel\Persistence\Reads;
use Override;
use Printshop\Printing\Domain\PageId;
use Printshop\Printing\Domain\PrintedText;
use Printshop\Printing\Domain\PrintedTextId;
use Printshop\Printing\Domain\PrintedTextRepository;

final readonly class SqlPrintedTextRepository implements PrintedTextRepository
{
    public function __construct(private Database $database, private Reads $reads) {}

    #[Override]
    public function get(PrintedTextId $id): PrintedText
    {
        return $this->database->get(PrintedText::class, 'FROM printed_texts WHERE id = ?', $id);
    }

    #[Override]
    public function nextPlace(PageId $pageId): int
    {
        $rows = $this->reads->rows('SELECT COUNT(*) + 1 AS place FROM printed_texts WHERE page_id = ?', $pageId);

        return array_first($rows)?->integer('place') ?? 1;
    }

    #[Override]
    public function save(PrintedText $printedText): void
    {
        $this->database->save('printed_texts', $printedText);
    }
}
