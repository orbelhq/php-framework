<?php

declare(strict_types=1);

namespace Orbel\Files\Filesystem;

use Iterator;
use Orbel\Domain\FileId;
use Orbel\Files\FilePieces;
use Orbel\Files\FileStore;
use Orbel\Files\TemporaryFile;
use Override;
use RuntimeException;

/**
 * A folder of this server, that another server does not see.
 *
 * @internal
 */
final readonly class LocalFileStore implements FileStore
{
    public function __construct(private string $folder) {}

    #[Override]
    public function put(string $batch, FileId $id, TemporaryFile $content): void
    {
        $folder = $this->folderOf($batch);

        // Another request can make the same parent at the same time.
        if (!is_dir($folder) && !mkdir($folder, 0o700, recursive: true) && !is_dir($folder)) {
            throw new RuntimeException('The folder of the files cannot be made.');
        }

        $content->copyTo("{$folder}/{$id->value}");
    }

    #[Override]
    public function read(string $batch, FileId $id): Iterator
    {
        $stream = fopen("{$this->folderOf($batch)}/{$id->value}", 'r');

        return FilePieces::of($stream === false ? throw new RuntimeException('A stored file is missing.') : $stream);
    }

    #[Override]
    public function remove(string $batch, FileId $id): void
    {
        $path = "{$this->folderOf($batch)}/{$id->value}";

        if (is_file($path) && !unlink($path)) {
            throw new RuntimeException('A stored file cannot be erased.');
        }

        if ($this->list($batch) === [] && is_dir($this->folderOf($batch))) {
            rmdir($this->folderOf($batch));
        }
    }

    #[Override]
    public function list(string $batch): array
    {
        $folder = $this->folderOf($batch);
        $names = is_dir($folder) ? array_diff((array) scandir($folder), ['.', '..']) : [];

        return array_values(array_map(static fn(string $name): FileId => new FileId($name), $names));
    }

    /** The last characters are drawn at random: 256 folders share the batches. */
    private function folderOf(string $batch): string
    {
        return "{$this->folder}/" . substr($batch, -2) . "/{$batch}";
    }
}
