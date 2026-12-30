<?php

declare(strict_types=1);

namespace Printshop\Orders\Application;

use Orbel\Validation\Length;

final class AddNoteInput
{
    #[Length(1, 200)]
    public string $text;

    public bool $isRefused = false;
}
