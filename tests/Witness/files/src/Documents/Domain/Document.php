<?php

declare(strict_types=1);

namespace Paperwork\Documents\Domain;

use Orbel\Domain\AggregateRoot;
use Orbel\Domain\FileId;

final class Document extends AggregateRoot
{
    private function __construct(
        public readonly DocumentId $id,
        public readonly OwnerId $ownerId,
        public private(set) FileId $file,
    ) {}

    public static function create(DocumentId $id, OwnerId $ownerId, FileId $file): self
    {
        return new self($id, $ownerId, $file);
    }

    public function replaceFile(FileId $file): void
    {
        $this->file = $file;
    }
}
