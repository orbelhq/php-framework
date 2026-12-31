<?php

declare(strict_types=1);

namespace Paperwork\Documents\Infrastructure;

use Orbel\Application\Caller;
use Orbel\Domain\FileId;
use Orbel\Persistence\Reads;
use Override;
use Paperwork\Documents\Application\DocumentQueries;
use Paperwork\Documents\Domain\DocumentId;
use Paperwork\Documents\Domain\Errors\DocumentNotFound;

final readonly class SqlDocumentQueries implements DocumentQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getFile(Caller $caller, DocumentId $documentId): FileId
    {
        $sql = 'SELECT file FROM documents WHERE id = ? AND owner_id = ?';
        $found = $this->reads->rows($sql, $documentId, $caller->id)[0] ?? throw DocumentNotFound::create();

        return new FileId($found->text('file'));
    }

    #[Override]
    public function getPicture(Caller $caller, DocumentId $documentId): FileId
    {
        $sql = 'SELECT file FROM documents WHERE id = ?';
        $found = $this->reads->rows($sql, $documentId)[0] ?? throw DocumentNotFound::create();

        return new FileId($found->text('file'));
    }
}
