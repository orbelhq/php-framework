<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Validation\Length;

final class CountNoteInput
{
    public string $title;

    #[Length(0, 6_000_000)]
    public string $text = '';
}
