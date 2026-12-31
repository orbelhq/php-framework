<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use Iterator;

/**
 * Another place than the disk of this server, that keeps the copies when the server is lost.
 *
 * @internal
 */
interface BackupStore
{
    /** @param string $copy the file of the copy */
    public function put(string $copy): void;

    /** @return list<string> */
    public function names(): array;

    /** @return Iterator<string> pieces: a copy can be larger than the memory */
    public function read(string $name): Iterator;
}
