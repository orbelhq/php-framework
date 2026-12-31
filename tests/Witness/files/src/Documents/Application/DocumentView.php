<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Application\View;
use Paperwork\Documents\Domain\DocumentId;

final readonly class DocumentView extends View
{
    public function __construct(
        public DocumentId $id,
        public string $name,
        public string $type,
        public int $size,
    ) {}
}
