<?php

declare(strict_types=1);

namespace Orbel\Files;

use Generator;
use RuntimeException;

/** @internal */
final class FilePieces
{
    private const int BYTES = 65_536;

    /**
     * @param resource $stream
     * @return Generator<string> from its start, so that a large file is never whole in memory
     */
    public static function of(mixed $stream): Generator
    {
        rewind($stream);

        while (!feof($stream)) {
            $piece = fread($stream, self::BYTES);

            yield $piece === false ? throw new RuntimeException('The disk stopped in the middle of a file.') : $piece;
        }
    }
}
