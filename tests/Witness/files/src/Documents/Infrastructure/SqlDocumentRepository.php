<?php

declare(strict_types=1);

namespace Paperwork\Documents\Infrastructure;

use Orbel\Persistence\Database;
use Override;
use Paperwork\Documents\Domain\Document;
use Paperwork\Documents\Domain\DocumentId;
use Paperwork\Documents\Domain\DocumentRepository;
use Paperwork\Documents\Domain\OwnerId;

final readonly class SqlDocumentRepository implements DocumentRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function get(DocumentId $id, OwnerId $ownerId): Document
    {
        return $this->database->get(Document::class, 'FROM documents WHERE id = ? AND owner_id = ?', $id, $ownerId);
    }

    #[Override]
    public function save(Document $document): void
    {
        $this->database->save('documents', $document);
    }

    #[Override]
    public function remove(Document $document): void
    {
        $this->database->remove('documents', $document);
    }
}
