<?php

declare(strict_types=1);

namespace Accounts\Notes\Application;

use Accounts\Notes\Domain\Note;
use Accounts\Notes\Domain\NoteId;
use Accounts\Notes\Domain\NoteRepository;
use Orbel\Application\Caller;
use Orbel\Observability\Log;

final readonly class WriteTaggedNote
{
    public function __construct(private NoteRepository $notes) {}

    public function run(Caller $caller, WriteTaggedNoteInput $input): NoteView
    {
        $note = new Note(NoteId::new(), $caller->id, $input->text);
        $this->notes->save($note);
        Log::info('note.tagged', 'A note has tags', ['tags' => count($input->tags)]);

        return NoteView::of($note);
    }
}
