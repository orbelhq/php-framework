<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use RuntimeException;

/**
 * The files that `orbel make:*` writes from the stubs of `src/Console/Stubs`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Stub
{
    /**
     * The stub with its placeholders replaced, such as `{{name}}` by `Product`.
     *
     * @param array<string, string> $values placeholder => value
     */
    public static function render(string $stub, array $values): string
    {
        return strtr(Files::contents(__DIR__ . '/Stubs/' . $stub . '.stub'), $values);
    }

    /**
     * Creates the files in the project, once none of them exists.
     *
     * @param array<string, string> $files path from the project => contents
     *
     * @return list<string> the files created
     *
     * @throws RuntimeException naming the first file that already exists, before any file is written
     */
    public static function create(string $basePath, array $files): array
    {
        $existing = array_find(array_keys($files), static fn(string $file): bool => is_file($basePath . '/' . $file));

        if ($existing !== null) {
            throw new RuntimeException(sprintf('%s already exists.', $existing));
        }

        $write = static fn(string $file, string $contents): string => self::write($basePath, $file, $contents);

        return array_map($write, array_keys($files), array_values($files));
    }

    /**
     * Writes a file of the project and its folder, over the file already there.
     *
     * @return string the path of the file from the project
     */
    public static function write(string $basePath, string $file, string $contents): string
    {
        $path = $basePath . '/' . $file;
        Folders::create(dirname($path), Folders::PROJECT_FOLDER);
        Files::write($path, $contents);

        return $file;
    }
}
