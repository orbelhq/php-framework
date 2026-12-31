<?php

declare(strict_types=1);

namespace Orbel\Console;

use FilesystemIterator;
use Orbel\Persistence\Migration\MigrationFolder;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * What the code of a project is, byte for byte. The command `orbel` computes the same one (G10).
 *
 * @internal
 */
final readonly class Fingerprint
{
    private const string VERSIONS = 'composer.lock';

    public function __construct(private string $root) {}

    public function code(): string
    {
        $files = $this->sources();

        if (is_file("{$this->root}/" . self::VERSIONS)) {
            $files[] = self::VERSIONS;
        }

        sort($files, SORT_STRING);
        $lines = array_map(fn(string $file): string => "{$file}\0{$this->hash($file)}\n", $files);

        return hash('sha256', implode('', $lines));
    }

    /** @return array<string, string> by the bare name of the file, also for a project made for one database */
    public function migrations(): array
    {
        $folders = ['', ...array_map(static fn(string $engine): string => "/{$engine}", MigrationFolder::ENGINES)];
        $hashes = [];

        foreach ($folders as $folder) {
            foreach ((array) glob("{$this->root}/migrations{$folder}/*.sql") as $path) {
                $hashes[basename((string) $path)] = (string) hash_file('sha256', (string) $path);
            }
        }

        return $hashes;
    }

    /** @return list<string> the files of `src`, without the hidden ones */
    private function sources(): array
    {
        if (!is_dir("{$this->root}/src")) {
            return [];
        }

        $flags = FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS;
        $isShown = static fn(SplFileInfo $file): bool => !str_starts_with($file->getFilename(), '.');
        $shown = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator("{$this->root}/src", $flags),
            $isShown,
        );
        $files = [];

        foreach (new RecursiveIteratorIterator($shown) as $file) {
            if ($file instanceof SplFileInfo) {
                $files[] = substr($file->getPathname(), strlen($this->root) + 1);
            }
        }

        return $files;
    }

    private function hash(string $file): string
    {
        return (string) hash_file('sha256', "{$this->root}/{$file}");
    }
}
