<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;

/**
 * The code of a project, as `orbel check` reads it: every PHP file outside the folders that hold none of it, and the
 * commands that its `composer.json` declares. A link to a folder is not followed: it is a bypass of its own.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ProjectCode
{
    /** Folders at the root of the project that hold no code of its own. */
    private const array OUTSIDE = ['.git', 'node_modules', 'storage', 'vendor'];

    /** The folders of the reference schema, with the middlewares of `bootstrap/`, and the settings of a tool. */
    private const string PLACES = '#^(bootstrap/(?i:middleware/.+|[^/]+)|(database|examples|public|src|tests)/.+'
        . '|\.[^/]+)$#D';

    /** The name that the layer `Interfaces` of a domain had: the rules of the layers no longer read it. */
    private const string FORMER = '#^(?:.+/)?src/[^/]+/Http(?=/)#';

    public function __construct(public string $basePath) {}

    /**
     * @return list<string> the files of its code, by path from its folder
     *
     * @throws FilesystemException when a folder cannot be listed or `composer.json` cannot be read
     */
    public function files(): array
    {
        $php = array_filter(Folders::files($this->basePath, self::OUTSIDE), self::isPhp(...));
        $commands = ComposerManifest::of($this->basePath)->bin();
        $bin = array_filter($commands, fn(string $file): bool => is_file($this->basePath . '/' . $file));

        return array_values(array_unique([...$php, ...$bin]));
    }

    /**
     * @return list<string> the files of its code, by absolute path
     *
     * @throws FilesystemException when a folder cannot be listed or `composer.json` cannot be read
     */
    public function paths(): array
    {
        return array_map(fn(string $file): string => $this->basePath . '/' . $file, $this->files());
    }

    /**
     * @return list<string> the links to a folder in its code, by path from its folder
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    public function folderLinks(): array
    {
        return Folders::links($this->basePath, self::OUTSIDE);
    }

    /**
     * The PHP files where a reader does not look for code, such as `config/api.php` or one at the root of the project.
     * The commands of `composer.json` and the settings of a tool, whose name starts with a dot, may be there. A
     * package, which has no `bootstrap/`, chooses its folders.
     *
     * @return list<string>
     *
     * @throws FilesystemException when a folder cannot be listed or `composer.json` cannot be read
     */
    public function strays(): array
    {
        if (!$this->isProject()) {
            return [];
        }

        $commands = ComposerManifest::of($this->basePath)->bin();

        return array_values(array_filter($this->files(), static fn(string $file): bool
            => preg_match(self::PLACES, $file) !== 1 && !in_array($file, $commands, true)));
    }

    /**
     * The folders `Http` of the domains, once each. A package, which has no `bootstrap/`, chooses its folders.
     *
     * @return list<string>
     *
     * @throws FilesystemException when a folder cannot be listed or `composer.json` cannot be read
     */
    public function formerLayers(): array
    {
        $files = $this->isProject() ? $this->files() : [];
        $folders = array_map(static function (string $file): string {
            preg_match(self::FORMER, $file, $match);

            return $match[0] ?? '';
        }, $files);

        return array_values(array_unique(array_filter($folders, static fn(string $folder): bool => $folder !== '')));
    }

    private function isProject(): bool
    {
        return is_dir($this->basePath . '/bootstrap');
    }

    private static function isPhp(string $file): bool
    {
        return str_ends_with($file, '.php');
    }
}
