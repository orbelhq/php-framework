<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Filesystem\Files;

/**
 * The `routes/v{n}.php` files of a project, one per version of the API. A file of another name, such as
 * `v1-draft.php` or `v02.php`, is no version and is never loaded.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class RoutesFiles
{
    /**
     * @return array<int, string> the path of each file, by version, in the order of the versions
     */
    public static function in(string $directory): array
    {
        $files = [];

        foreach (Files::matching($directory . '/v*.php') as $file) {
            $files += self::versioned($file);
        }

        ksort($files);

        return $files;
    }

    /**
     * @return array<int, string> the file by its version, or nothing for a file of another name
     */
    private static function versioned(string $file): array
    {
        $matched = preg_match('/^v(0|[1-9][0-9]*)\.php\z/', basename($file), $match) === 1;

        return $matched ? [(int) $match[1] => $file] : [];
    }
}
