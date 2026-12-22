<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use JsonException;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Http\HttpException;

/**
 * The file of a {@see JsonTable}: read whole, replaced whole, and changed under its lock, `<table>.json.lock`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RowsFile
{
    /** The most bytes of the file, 8 MiB: every request reads it whole. */
    private const int MAX_BYTES = 8 * 1024 * 1024;

    private const string FULL = 'The JSON file of "%s" would exceed 8 MiB: move its rows to a database with '
        . 'STORAGE_DRIVER=database.';

    public function __construct(private string $path) {}

    /**
     * The name of the table: `users` for `users.json`.
     */
    public function table(): string
    {
        return basename($this->path, '.json');
    }

    /**
     * The rows by id, a deleted row being null. No lock is needed: the file is only ever replaced whole.
     *
     * @return array<int, array<array-key, mixed>|null>
     *
     * @throws JsonException when the file is corrupted
     */
    public function rows(): array
    {
        return JsonRows::rows(Files::read($this->path) ?? '');
    }

    /**
     * Runs the change on the rows under the lock of the table, shared by every worker of the machine: two requests
     * never read the same rows and write over each other.
     *
     * @template R
     *
     * @param Closure(array<int, array<array-key, mixed>|null>): R $change
     *
     * @return R
     *
     * @throws JsonException when the file is corrupted
     */
    public function changing(Closure $change): mixed
    {
        Folders::create(dirname($this->path), Folders::PRIVATE_FOLDER);
        $lock = Files::open($this->path . '.lock', Files::PRIVATE_FILE);

        try {
            $lock->lock(LOCK_EX);

            return $change($this->rows());
        } finally {
            $lock->close();
        }
    }

    /**
     * Replaces the file in one step: a full disk leaves the old file whole, and a reader sees the old rows or the new
     * ones, never half of them.
     *
     * @param array<int, array<array-key, mixed>|null> $rows
     */
    public function replace(array $rows): void
    {
        $this->store(JsonRows::encode($rows));
    }

    /**
     * Replaces the file with rows that may be more or larger, unless it would be full: the cause of the 507, which
     * only the log shows, says what to do.
     *
     * @param array<int, array<array-key, mixed>|null> $rows
     *
     * @throws HttpException 507 when the file would exceed 8 MiB
     */
    public function grow(array $rows): void
    {
        $contents = JsonRows::encode($rows);

        if (strlen($contents) > self::MAX_BYTES) {
            throw new HttpException(507, 'The storage is full.')->causedBy(
                new ModelException(sprintf(self::FULL, $this->table())),
            );
        }

        $this->store($contents);
    }

    private function store(string $contents): void
    {
        Files::replace($this->path, $contents, Files::PRIVATE_FILE);
    }
}
