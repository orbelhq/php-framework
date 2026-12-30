<?php

declare(strict_types=1);

namespace Accounts\Notes\Application;

use Orbel\Validation\Length;

final class WriteNoteInput
{
    #[Length(1, 200)]
    public string $text;
}
