<?php

declare(strict_types=1);

namespace Orbel\Files;

use LogicException;
use Orbel\Domain\FileId;

/** An action receives it to store a file that it makes, or to remove one. */
final readonly class Files
{
    /** @internal */
    public function __construct(private ActionFiles $files, private StoredFiles $stored) {}

    /** The core erases this file, unless the action saves its identifier in an aggregate. */
    public function add(FileContent $file): FileId
    {
        if (!MediaType::isWellWritten($file->type)) {
            throw new LogicException("A file has a type such as 'text/csv', not '{$file->type}' (B41).");
        }

        $content = TemporaryFile::open();
        $content->write($file->content);
        $made = new ReceivedFile(UploadedFile::of($file->name, $file->type, $content->size()), $content);
        $this->files->add($made);

        return $made->file->id;
    }

    /** The file is erased in the background, once the action succeeded. */
    public function remove(FileId $id): void
    {
        $this->stored->remove([$id->value]);
    }
}
