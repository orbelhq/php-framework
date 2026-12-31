<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use ArrayIterator;
use Iterator;
use Orbel\Persistence\Backup\BackupStore;
use Override;

/** Another server that never fails. */
final class MemoryBackupStore implements BackupStore
{
    /** @param array<string, string> $copies the content of each one */
    public function __construct(public array $copies = []) {}

    #[Override]
    public function put(string $copy): void
    {
        $this->copies[basename($copy)] = (string) file_get_contents($copy);
    }

    #[Override]
    public function names(): array
    {
        return array_keys($this->copies);
    }

    #[Override]
    public function read(string $name): Iterator
    {
        return new ArrayIterator(str_split($this->copies[$name] ?? '', 1_000));
    }
}
