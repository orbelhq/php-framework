<?php

declare(strict_types=1);

namespace Printshop\Statistics\Domain;

interface NoteCountRepository
{
    public function getOrStart(NoteCountId $id): NoteCount;

    public function save(NoteCount $noteCount): void;
}
