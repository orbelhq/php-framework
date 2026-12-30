<?php

declare(strict_types=1);

namespace Printshop\Statistics\Infrastructure;

use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;
use Printshop\Statistics\Application\NoteCountQueries;
use Printshop\Statistics\Application\NoteCountView;
use Printshop\Statistics\Domain\NoteCountId;

final readonly class SqlNoteCountQueries implements NoteCountQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getCount(Caller $caller, NoteCountId $orderId): NoteCountView
    {
        $counts = $this->reads->list(NoteCountView::class, 'FROM note_counts WHERE id = ?', $orderId);

        return $counts[0] ?? new NoteCountView(0);
    }
}
