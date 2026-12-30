<?php

declare(strict_types=1);

namespace Accounts\Notes\Application;

use Accounts\Notes\Domain\Errors\NoteRefused;
use Accounts\Notes\Domain\Note;
use Accounts\Notes\Domain\NoteId;
use Accounts\Notes\Domain\NoteRepository;
use Orbel\Application\Caller;

final readonly class WriteRefusedNote
{
    public function __construct(private NoteRepository $notes) {}

    public function run(Caller $caller, WriteNoteInput $input): NoteView
    {
        $this->notes->save(new Note(NoteId::new(), $caller->id, $input->text));

        throw new NoteRefused();
    }
}
