<?php

declare(strict_types=1);

namespace Accounts\Notes\Application;

use Accounts\Notes\Domain\NoteId;
use Orbel\Application\Caller;

interface NoteQueries
{
    public function getNote(Caller $caller, NoteId $noteId): NoteView;

    public function countNotes(Caller $caller, CountNotesInput $input): NoteCountView;
}
