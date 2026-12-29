<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Application\Caller;

final readonly class CountNote
{
    public function run(Caller $caller, CountNoteInput $input): NoteCountView
    {
        return new NoteCountView(mb_strlen($input->title), mb_strlen($input->text));
    }
}
