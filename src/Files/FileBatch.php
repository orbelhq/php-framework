<?php

declare(strict_types=1);

namespace Orbel\Files;

use Orbel\Domain\FileId;

/**
 * The files of one action in progress.
 *
 * @internal
 */
final class FileBatch
{
    public readonly string $id;

    /** @var list<string> what the store can hold, whatever the tries that failed */
    public private(set) array $files = [];

    public function __construct()
    {
        $this->id = FileId::new()->value;
    }

    public function hold(UploadedFile $file): void
    {
        $this->files[] = $file->id->value;
    }
}
