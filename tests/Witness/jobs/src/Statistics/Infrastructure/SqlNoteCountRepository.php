<?php

declare(strict_types=1);

namespace Printshop\Statistics\Infrastructure;

use Orbel\Persistence\Database;
use Orbel\Persistence\NotFound;
use Override;
use Printshop\Statistics\Domain\NoteCount;
use Printshop\Statistics\Domain\NoteCountId;
use Printshop\Statistics\Domain\NoteCountRepository;

final readonly class SqlNoteCountRepository implements NoteCountRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function getOrStart(NoteCountId $id): NoteCount
    {
        try {
            return $this->database->get(NoteCount::class, 'FROM note_counts WHERE id = ?', $id);
        } catch (NotFound) {
            return NoteCount::start($id);
        }
    }

    #[Override]
    public function save(NoteCount $noteCount): void
    {
        $this->database->save('note_counts', $noteCount);
    }
}
