<?php

declare(strict_types=1);

namespace Accounts\Notes\Infrastructure;

use Accounts\Notes\Application\NoteQueries;
use Accounts\Notes\Application\NoteView;
use Accounts\Notes\Domain\NoteId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlNoteQueries implements NoteQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getNote(Caller $caller, NoteId $noteId): NoteView
    {
        return $this->reads->get(NoteView::class, 'FROM notes WHERE id = ? AND owner_id = ?', $noteId, $caller->id);
    }
}
