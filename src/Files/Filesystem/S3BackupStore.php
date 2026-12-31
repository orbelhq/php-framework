<?php

declare(strict_types=1);

namespace Orbel\Files\Filesystem;

use Iterator;
use Orbel\Persistence\Backup\BackupStore;
use Override;
use RuntimeException;

/**
 * A bucket that holds only the copies of the database (G12).
 *
 * @internal
 */
final readonly class S3BackupStore implements BackupStore
{
    /** S3 takes 10,000 parts, so a copy of 5 TB. R2 wants the same size for each part, except the last. */
    private const int BYTES_OF_A_PART = 536_870_912;

    public function __construct(private S3Bucket $bucket, private int $bytesOfAPart = self::BYTES_OF_A_PART) {}

    #[Override]
    public function put(string $copy): void
    {
        $content = fopen($copy, 'r');
        $content !== false || throw new RuntimeException("{$copy} cannot be read.");

        $whole = S3Content::of($content);

        if ($whole->size > $this->bytesOfAPart) {
            $this->bucket->putParts(basename($copy), $whole->parts($this->bytesOfAPart));
        } else {
            $this->bucket->put(basename($copy), $content);
        }
    }

    #[Override]
    public function names(): array
    {
        return $this->bucket->keys('');
    }

    #[Override]
    public function read(string $name): Iterator
    {
        return $this->bucket->get($name);
    }
}
