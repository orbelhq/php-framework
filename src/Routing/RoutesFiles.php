<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Filesystem\Files;

/**
 * The routes files of a project that has a file per version of the API: `routes/v{n}.php`, then the files of the
 * `routes/v{n}/` folder by name, such as `routes/v1/users.php` for the routes of one domain. A file or folder of
 * another name, such as `v1-draft.php` or `v02/`, is no version and is never loaded.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class RoutesFiles
{
    /** The file that lists the domains of every version, in the same folder. */
    public const string API = 'api.php';

    /**
     * @return array<int, list<string>> the paths of the files of each version, in the order of the versions
     */
    public static function in(string $directory): array
    {
        $files = [];

        foreach (self::versions($directory) as $version) {
            $prefix = sprintf('%s/v%d', $directory, $version);
            $found = [...Files::matching($prefix . '.php'), ...Files::matching($prefix . '/*.php')];
            $files[$version] = array_values(array_filter($found, is_file(...)));
        }

        return array_filter($files, static fn(array $paths): bool => $paths !== []);
    }

    /**
     * @return list<int> the versions that a file or a folder of the directory names, in order
     */
    private static function versions(string $directory): array
    {
        $names = array_map(basename(...), Files::matching($directory . '/v*'));
        $versions = array_filter(array_map(self::versionOf(...), $names), is_int(...));
        sort($versions);

        return array_values(array_unique($versions));
    }

    private static function versionOf(string $name): ?int
    {
        return preg_match('/^v(0|[1-9][0-9]*)(?:\.php)?\z/', $name, $match) === 1 ? (int) $match[1] : null;
    }
}
