<?php

declare(strict_types=1);

namespace Printshop\Archives\Domain;

interface ArchivedNoteRepository
{
    public function save(ArchivedNote $archivedNote): void;
}
