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
        foreach (array_keys($files) as $file) {
            if (is_file($basePath . '/' . $file)) {
                throw new RuntimeException(sprintf('%s already exists.', $file));
            }
        }

        foreach ($files as $file => $contents) {
            $path = $basePath . '/' . $file;
            Folders::create(dirname($path), Folders::PROJECT_FOLDER);
            Files::write($path, $contents);
        }

        return array_keys($files);
    }
}
