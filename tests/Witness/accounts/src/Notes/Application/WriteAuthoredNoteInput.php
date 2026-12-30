<?php

declare(strict_types=1);

namespace Accounts\Notes\Application;

use Accounts\Notes\Domain\Author;
use Orbel\Validation\Length;

final class WriteAuthoredNoteInput
{
    #[Length(1, 200)]
    public string $text;

    public ?Author $author = null;
}
