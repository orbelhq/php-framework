<?php

declare(strict_types=1);

namespace Accounts\Notes\Application;

use Accounts\Notes\Domain\Note;
use Accounts\Notes\Domain\NoteId;
use Accounts\Notes\Domain\NoteRepository;
use Orbel\Application\Caller;
use Orbel\Observability\Log;

final readonly class WriteAuthoredNote
{
    public function __construct(private NoteRepository $notes) {}

    public function run(Caller $caller, WriteAuthoredNoteInput $input): NoteView
    {
        $note = new Note(NoteId::new(), $caller->id, $input->text);
        $this->notes->save($note);
        Log::info('note.authored', 'A note says its author', ['author' => $input->author->name ?? '']);

        return NoteView::of($note);
    }
}
