<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The files that a project wrote in `src/`.
 *
 * @internal
 */
final readonly class SourceFiles
{
    private const string PHP_FILE = '~^/?(\w+/)*\w+\.php$~';

    public string $folder;

    public function __construct(string $root)
    {
        $this->folder = "{$root}/src/";
    }

    /** @return list<string> the ones of this layer, in each domain */
    public function ofLayer(string $layer): array
    {
        $folders = glob("{$this->folder}*/{$layer}", GLOB_ONLYDIR);

        return array_merge(...array_map(self::in(...), $folders === false ? [] : $folders));
    }

    public function holds(string $file): bool
    {
        return str_starts_with($file, $this->folder);
    }

    public function domainOf(string $file): string
    {
        return explode('/', substr($file, strlen($this->folder)))[0];
    }

    /** @return list<string> the PHP files that no editor hides, also in its folders, always in the same order. */
    public static function in(string $folder): array
    {
        if (!is_dir($folder)) {
            return [];
        }

        $entries = new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS);
        $paths = array_map(strval(...), array_keys(iterator_to_array(new RecursiveIteratorIterator($entries))));
        sort($paths);

        return array_values(array_filter(
            $paths,
            static fn(string $path): bool => preg_match(self::PHP_FILE, substr($path, strlen($folder))) === 1,
        ));
    }
}
