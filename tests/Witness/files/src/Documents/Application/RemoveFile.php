<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Application\Caller;
use Orbel\Files\Files;
use Paperwork\Documents\Domain\DocumentId;
use Paperwork\Documents\Domain\DocumentRepository;
use Paperwork\Documents\Domain\OwnerId;

final readonly class RemoveFile
{
    public function __construct(private DocumentRepository $documents, private Files $files) {}

    public function run(Caller $caller, DocumentId $documentId, OutcomeInput $input): void
    {
        $document = $this->documents->get($documentId, new OwnerId($caller->id));
        $this->files->remove($document->file);
        $input->outcome->finish();
    }
}
