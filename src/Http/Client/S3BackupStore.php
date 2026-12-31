<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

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
    public function __construct(private S3Bucket $bucket) {}

    #[Override]
    public function put(string $copy): void
    {
        $content = fopen($copy, 'r');
        $content !== false || throw new RuntimeException("{$copy} cannot be read.");

        $this->bucket->put(basename($copy), $content);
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
