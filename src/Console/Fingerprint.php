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

    /** Where `orbel add --copy` puts the code of a package (K9). */
    private const string PACKAGES = 'packages';

    public function __construct(private string $root) {}

    public function code(): string
    {
        $files = [...$this->filesOf('src'), ...$this->filesOf(self::PACKAGES)];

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

    /** @return list<string> the files of one folder that are counted */
    private function filesOf(string $folder): array
    {
        if (!is_dir("{$this->root}/{$folder}")) {
            return [];
        }

        $flags = FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS;
        $counted = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator("{$this->root}/{$folder}", $flags),
            fn(SplFileInfo $file): bool => $this->isCounted($file),
        );
        $files = [];

        foreach (new RecursiveIteratorIterator($counted) as $file) {
            if ($file instanceof SplFileInfo) {
                $files[] = $this->pathFromTheRoot($file);
            }
        }

        return $files;
    }

    /** A copied package keeps its tests, its documentation, and `vendor` on the machine where somebody works in it. */
    private function isCounted(SplFileInfo $file): bool
    {
        $leftOut = $file->isDir() ? '(tests|vendor)' : '[^/]+\.md';

        return !str_starts_with($file->getFilename(), '.')
            && preg_match("~\A" . self::PACKAGES . "/[^/]+/{$leftOut}\z~", $this->pathFromTheRoot($file)) !== 1;
    }

    private function pathFromTheRoot(SplFileInfo $file): string
    {
        return substr($file->getPathname(), strlen($this->root) + 1);
    }

    private function hash(string $file): string
    {
        return (string) hash_file('sha256', "{$this->root}/{$file}");
    }
}
