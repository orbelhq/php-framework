<?php

declare(strict_types=1);

namespace Accounts\Notes\Application;

use Accounts\Notes\Domain\NoteId;
use Orbel\Application\View;

final readonly class NoteView extends View
{
    public function __construct(public NoteId $id, public string $ownerId, public string $text) {}
}
