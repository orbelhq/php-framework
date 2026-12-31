<?php

declare(strict_types=1);

namespace Orbel\Files;

use Iterator;
use Orbel\Domain\FileId;
use RuntimeException;

/**
 * Where the files are. A batch holds the ones of one action, so that they are found again without the database.
 *
 * @internal
 */
interface FileStore
{
    public function put(string $batch, FileId $id, TemporaryFile $content): void;

    /**
     * @return Iterator<string> never the whole file in memory
     * @throws RuntimeException at once when the disk does not give it
     */
    public function read(string $batch, FileId $id): Iterator;

    /** A file that is not there any more is removed too. */
    public function remove(string $batch, FileId $id): void;

    /** @return list<FileId> */
    public function list(string $batch): array;
}
