<?php

declare(strict_types=1);

namespace Printshop\Archives\Application;

use Orbel\Application\Caller;
use Orbel\Observability\Log;
use Printshop\Archives\Domain\ArchivedNote;
use Printshop\Archives\Domain\ArchivedNoteId;
use Printshop\Archives\Domain\ArchivedNoteRepository;

final readonly class ArchiveNote
{
    public function __construct(private ArchivedNoteRepository $archivedNotes) {}

    public function run(Caller $caller, string $orderId, string $text): void
    {
        if ($text === 'bulky') {
            Log::info('archive.busy', 'The archive starts a long work');
            sleep(4);
        }

        $this->archivedNotes->save(ArchivedNote::archive(ArchivedNoteId::new(), $orderId, $text));
    }
}
