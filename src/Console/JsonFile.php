<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;

/**
 * A JSON file of the project or of Composer, read as an array.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class JsonFile
{
    /**
     * @return array<mixed> its values, or none when the file is missing or holds no JSON object or list
     *
     * @throws FilesystemException when the file exists and cannot be read
     */
    public static function decoded(string $path): array
    {
        $contents = Files::read($path);
        $decoded = $contents === null ? null : json_decode($contents, true);

        return is_array($decoded) ? $decoded : [];
    }
}
