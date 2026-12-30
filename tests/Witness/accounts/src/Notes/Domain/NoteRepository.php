<?php

declare(strict_types=1);

namespace Accounts\Notes\Domain;

interface NoteRepository
{
    public function save(Note $note): void;
}
