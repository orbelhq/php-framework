<?php

declare(strict_types=1);

namespace Orbel\Files;

use Orbel\Validation\FieldPath;
use Orbel\Validation\Reader\ValueReader;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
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

    /** Raw bytes have no type in JSON Schema: the body says which media types it takes. */
    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        return new Schema();
    }
}
