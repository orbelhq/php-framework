<?php

declare(strict_types=1);

namespace Orbel\Files;

use Orbel\Validation\FieldPath;
use Orbel\Validation\ValueReader;
use Override;

/** @internal */
final readonly class UploadedFileReader implements ValueReader
{
    #[Override]
    public function read(mixed $sent, FieldPath $path): ?UploadedFile
    {
        if ($sent instanceof UploadedFile) {
            return $sent;
        }

        $path->refuse('wrong_type', 'must be a file');

        return null;
    }
}
