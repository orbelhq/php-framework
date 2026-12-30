<?php

declare(strict_types=1);

namespace Printshop\Archives\Infrastructure;

use Orbel\Persistence\Database;
use Override;
use Printshop\Archives\Domain\ArchivedNote;
use Printshop\Archives\Domain\ArchivedNoteRepository;

final readonly class SqlArchivedNoteRepository implements ArchivedNoteRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(ArchivedNote $archivedNote): void
    {
        $this->database->save('archived_notes', $archivedNote);
    }
}
