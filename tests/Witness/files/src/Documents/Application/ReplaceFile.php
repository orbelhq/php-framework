<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Application\Caller;
use Paperwork\Documents\Domain\DocumentId;
use Paperwork\Documents\Domain\DocumentRepository;
use Paperwork\Documents\Domain\OwnerId;

final readonly class ReplaceFile
{
    public function __construct(private DocumentRepository $documents) {}

    public function run(Caller $caller, DocumentId $documentId, ReplaceFileInput $input): void
    {
        $document = $this->documents->get($documentId, new OwnerId($caller->id));

        if ($input->file !== null) {
            $document->replaceFile($input->file->id);
            $this->documents->save($document);
        }

        $input->outcome->finish();
    }
}
