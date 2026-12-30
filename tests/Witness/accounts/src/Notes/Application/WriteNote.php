<?php

declare(strict_types=1);

namespace Accounts\Notes\Application;

use Accounts\Notes\Domain\Note;
use Accounts\Notes\Domain\NoteId;
use Accounts\Notes\Domain\NoteRepository;
use Orbel\Application\Caller;

final readonly class WriteNote
{
    public function __construct(private NoteRepository $notes) {}

    public function run(Caller $caller, WriteNoteInput $input): NoteView
    {
        $note = new Note(NoteId::new(), $caller->id, $input->text);
        $this->notes->save($note);

        return NoteView::of($note);
    }
}
