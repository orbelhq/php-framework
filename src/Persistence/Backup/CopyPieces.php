<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use Iterator;
use RuntimeException;
use SplFileObject;

/** @internal */
final class CopyPieces
{
    /** @param Iterator<string> $pieces */
    public static function write(Iterator $pieces, string $file): void
    {
        $written = new SplFileObject($file, 'w');

        foreach ($pieces as $piece) {
            if ($written->fwrite($piece) !== strlen($piece)) {
                throw new RuntimeException("{$file} cannot be written. Is the disk full?");
            }
        }
    }
}
