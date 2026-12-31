<?php

declare(strict_types=1);

namespace Paperwork\Documents\Domain;

interface DocumentRepository
{
    public function get(DocumentId $id, OwnerId $ownerId): Document;

    public function save(Document $document): void;

    public function remove(Document $document): void;
}
