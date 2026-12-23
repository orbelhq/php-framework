<?php

declare(strict_types=1);

namespace Orbel\Validation\Types;

use Orbel\Validation\Place;
use Override;
use Psr\Http\Message\UploadedFileInterface;

/**
 * A file of a form that arrived whole.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class FileType implements ValueType
{
    #[Override]
    public function read(mixed $value, Place $place): ?UploadedFileInterface
    {
        return $value instanceof UploadedFileInterface && $value->getError() === UPLOAD_ERR_OK
            ? $value
            : $place->refuse('must be an uploaded file');
    }

    #[Override]
    public function schema(): array
    {
        return ['type' => 'string', 'format' => 'binary'];
    }
}
