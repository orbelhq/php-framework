<?php

declare(strict_types=1);

namespace Orbel\Files;

use SensitiveParameter;

/** A whole file: `new FileContent('invoice.pdf', 'application/pdf', $pdf)`. */
final readonly class FileContent
{
    public function __construct(
        public string $name,
        public string $type,
        #[SensitiveParameter]
        public string $content,
    ) {}
}
