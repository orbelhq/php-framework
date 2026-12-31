<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Application\Caller;
use Orbel\Domain\FileId;
use Paperwork\Documents\Domain\DocumentId;

interface DocumentQueries
{
    public function getFile(Caller $caller, DocumentId $documentId): FileId;

    public function getPicture(Caller $caller, DocumentId $documentId): FileId;
}
