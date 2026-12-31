<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery;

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

    private const string HIDDEN = '~/\.~';

    public string $folder;

    public function __construct(string $root)
    {
        $this->folder = "{$root}/src/";
    }

    /** @return list<string> the ones of this layer, in each domain */
    public function ofLayer(string $layer): array
    {
        return array_merge(...array_map(self::in(...), $this->foldersOf($layer)));
    }

    /** @return list<string> also the ones that are not PHP, or whose name has a sign that PHP does not accept */
    public function everyFileOf(string $layer): array
    {
        return array_merge(...array_map(self::visibleIn(...), $this->foldersOf($layer)));
    }

    /** @return list<string> */
    private function foldersOf(string $layer): array
    {
        $folders = glob("{$this->folder}*/{$layer}", GLOB_ONLYDIR);

        return $folders === false ? [] : $folders;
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
        return array_values(array_filter(
            self::visibleIn($folder),
            static fn(string $path): bool => preg_match(self::PHP_FILE, substr($path, strlen($folder))) === 1,
        ));
    }

    /** @return list<string> */
    private static function visibleIn(string $folder): array
    {
        if (!is_dir($folder)) {
            return [];
        }

        $entries = new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS);
        $paths = array_map(strval(...), array_keys(iterator_to_array(new RecursiveIteratorIterator($entries))));
        sort($paths);

        return array_values(array_filter(
            $paths,
            static fn(string $path): bool => preg_match(self::HIDDEN, substr($path, strlen($folder))) === 0,
        ));
    }

    /** @return string empty for another file, such as a template: it would run if PHP looked for a class in it */
    public static function classIn(string $file): string
    {
        $code = php_strip_whitespace($file);
        $name = basename($file, '.php');
        preg_match('/\bnamespace\s+([\w\\\\]+)/', $code, $namespace);

        return match (true) {
            preg_match("/\b(class|interface|trait|enum)\s+{$name}\b/", $code) !== 1 => '',
            $namespace === [] => $name,
            default => "{$namespace[1]}\\{$name}",
        };
    }
}
