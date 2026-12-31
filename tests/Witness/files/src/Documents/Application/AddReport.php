<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Application\Caller;
use Orbel\Files\FileContent;
use Orbel\Files\Files;
use Paperwork\Documents\Domain\Document;
use Paperwork\Documents\Domain\DocumentId;
use Paperwork\Documents\Domain\DocumentRepository;
use Paperwork\Documents\Domain\OwnerId;

final readonly class AddReport
{
    public function __construct(private DocumentRepository $documents, private Files $files) {}

    public function run(Caller $caller, AddReportInput $input): DocumentView
    {
        $report = new FileContent('report.csv', 'text/csv', $input->content);
        $document = Document::create(DocumentId::new(), new OwnerId($caller->id), $this->files->add($report));
        $this->documents->save($document);
        $input->outcome->finish();

        return new DocumentView($document->id, $report->name, $report->type, strlen($report->content));
    }
}
