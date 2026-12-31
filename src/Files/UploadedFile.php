<?php

declare(strict_types=1);

namespace Orbel\Files;

use Orbel\Domain\FileId;

/** A stored file. The core erases it, unless the action saves its identifier in an aggregate. */
final readonly class UploadedFile
{
    /**
     * @param string $name for a person: never a path
     * @param int $size in bytes
     */
    private function __construct(public FileId $id, public string $name, public string $type, public int $size) {}

    /** @internal */
    public static function of(string $name, string $type, int $size): self
    {
        return new self(FileId::new(), FileName::of($name), $type, $size);
    }
}
