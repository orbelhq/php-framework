<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Iterator;
use Orbel\Domain\FileId;
use Orbel\Files\FileStore;
use Orbel\Files\TemporaryFile;
use Override;
use RuntimeException;

/**
 * The files of one test. They go away with it.
 *
 * @internal
 */
final class MemoryFileStore implements FileStore
{
    /** @var array<string, array<string, TemporaryFile>> by batch, then by identifier */
    public private(set) array $files = [];

    #[Override]
    public function put(string $batch, FileId $id, TemporaryFile $content): void
    {
        $this->files[$batch][$id->value] = $content;
    }

    #[Override]
    public function read(string $batch, FileId $id): Iterator
    {
        $file = $this->files[$batch][$id->value] ?? throw new RuntimeException('This file is not on the disk.');

        return $file->pieces();
    }

    #[Override]
    public function remove(string $batch, FileId $id): void
    {
        unset($this->files[$batch][$id->value]);
    }

    #[Override]
    public function list(string $batch): array
    {
        return array_map(
            static fn(string $id): FileId => new FileId($id),
            array_keys($this->files[$batch] ?? []),
        );
    }
}
