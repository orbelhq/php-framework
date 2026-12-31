<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Application\Caller;
use Paperwork\Documents\Domain\Document;
use Paperwork\Documents\Domain\DocumentId;
use Paperwork\Documents\Domain\DocumentRepository;
use Paperwork\Documents\Domain\OwnerId;

final readonly class ShareFile
{
    public function __construct(private DocumentRepository $documents) {}

    public function run(Caller $caller, DocumentId $documentId, OutcomeInput $input): void
    {
        $document = $this->documents->get($documentId, new OwnerId($caller->id));
        $this->documents->save(Document::create(DocumentId::new(), $document->ownerId, $document->file));
        $input->outcome->finish();
    }
}
