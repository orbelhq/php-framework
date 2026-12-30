<?php

declare(strict_types=1);

namespace Accounts\Notes\Infrastructure;

use Accounts\Notes\Domain\Note;
use Accounts\Notes\Domain\NoteRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlNoteRepository implements NoteRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(Note $note): void
    {
        $this->database->save('notes', $note);
    }
}
