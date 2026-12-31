<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Application\Caller;
use Paperwork\Documents\Domain\Document;
use Paperwork\Documents\Domain\DocumentId;
use Paperwork\Documents\Domain\DocumentRepository;
use Paperwork\Documents\Domain\OwnerId;

final readonly class AddDocument
{
    public function __construct(private DocumentRepository $documents) {}

    public function run(Caller $caller, AddDocumentInput $input): DocumentView
    {
        $document = Document::create(DocumentId::new(), new OwnerId($caller->id), $input->file->id);
        $this->documents->save($document);
        $input->outcome->finish();

        return new DocumentView($document->id, $input->file->name, $input->file->type, $input->file->size);
    }
}
