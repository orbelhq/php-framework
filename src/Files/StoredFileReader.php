<?php

declare(strict_types=1);

namespace Orbel\Files;

use Orbel\Domain\FileId;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;

/** @internal */
final readonly class StoredFileReader
{
    public function __construct(private Source $database, private FileStore $fileStore) {}

    /** @throws FileNotFound when no aggregate keeps it any more */
    public function read(FileId $id): StoredFile
    {
        $sql = "SELECT batch, name, type, size FROM stored_files WHERE id = ? AND state = 'kept'";
        $found = $this->database->rows(Statement::of($sql, [$id->value]))[0] ?? throw new FileNotFound();

        $content = $this->fileStore->read($found->text('batch'), $id);
        // The first piece is read now, while the caller can still receive an error.
        $content->rewind();

        return new StoredFile(
            $found->text('name'),
            $found->text('type'),
            $found->integer('size'),
            $content,
        );
    }
}
