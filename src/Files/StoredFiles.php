<?php

declare(strict_types=1);

namespace Orbel\Files;

use Closure;
use Orbel\Domain\FileId;
use Orbel\Observability\Log;
use Orbel\Persistence\Aggregate\AggregateFiles;
use Orbel\Persistence\Aggregate\TableWriter;
use Orbel\Persistence\Row;
use Orbel\Persistence\Transaction\Transaction;
use Override;
use Throwable;

/**
 * Knows each file. It is `added`, then `kept` by an aggregate, then `removed` until it is erased.
 *
 * @internal
 */
final readonly class StoredFiles implements AggregateFiles
{
    /** After it, no action still runs, so the cleaning closes the batch (B6). */
    private const string LIFE_OF_A_BATCH = '+24 hours';

    public function __construct(private Transaction $transaction, private FileStore $fileStore) {}

    /**
     * Before anything is stored, so that a sudden stop leaves nothing that nobody knows.
     *
     * @param list<UploadedFile> $files
     */
    public function open(string $batch, array $files): void
    {
        $this->transaction->run(function () use ($batch, $files): void {
            $end = $this->transaction->currentTime()->modify(self::LIFE_OF_A_BATCH);
            $this->transaction->execute('INSERT INTO file_batches (id, close_at) VALUES (?, ?)', $batch, $end);
            $this->note($batch, $files);
        });
    }

    /** @param list<UploadedFile> $files */
    public function note(string $batch, array $files): void
    {
        new TableWriter($this->transaction, 'stored_files')->insert(array_map(
            static fn(UploadedFile $file): array => [
                'id' => $file->id->value,
                'batch' => $batch,
                'name' => $file->name,
                'type' => $file->type,
                'size' => $file->size,
                'state' => 'added',
            ],
            $files,
        ));
    }

    public function put(string $batch, ReceivedFile $received): void
    {
        $this->fileStore->put($batch, $received->file->id, $received->content);
    }

    /**
     * Erases what no aggregate kept. The batches go last: a stop before it is done again.
     *
     * @param array<string, list<string>> $batches the files that the store can hold, by batch
     */
    public function close(array $batches): void
    {
        $left = $this->transaction->run(function () use ($batches): array {
            $kept = $this->keptIn(array_keys($batches));
            $left = array_filter(array_map(
                static fn(array $files): array => array_values(array_diff($files, $kept)),
                $batches,
            ));
            $this->forget(array_keys(array_diff_key($batches, $left)));

            return $left;
        });

        if ($left === []) {
            return;
        }

        $this->eraseInTurn(
            array_keys($left),
            fn(string $batch): bool => $this->eraseAll($left[$batch] ?? [], $batch),
            $this->forget(...),
        );
    }

    /**
     * After a sudden stop, only the store knows what it holds.
     *
     * @param list<string> $batches
     */
    public function closeAbandoned(array $batches): void
    {
        $found = [];
        shuffle($batches);

        try {
            foreach ($batches as $batch) {
                $this->find($batch, $found);
            }
        } finally {
            $this->close($found);
        }
    }

    /** @param array<string, list<string>> $found the files of each batch */
    private function find(string $batch, array &$found): void
    {
        self::isDone(function () use ($batch, &$found): void {
            $found[$batch] = array_column($this->fileStore->list($batch), 'value');
        });
    }

    #[Override]
    public function follow(array $before, array $after): void
    {
        $this->keep(array_values(array_unique(array_diff($after, $before))));
        $replaced = array_values(array_diff($before, $after));

        if ($replaced === []) {
            return;
        }

        $this->remove($replaced);
        $this->transaction->afterCommit(fn() => $this->erase($replaced));
    }

    #[Override]
    public function remove(array $ids): void
    {
        if ($ids !== []) {
            $this->transaction->execute(
                "UPDATE stored_files SET state = 'removed', erase_at = ? WHERE id IN (?)",
                $this->transaction->currentTime(),
                $ids,
            );
        }
    }

    /**
     * The lines go last: a stop before it is done again.
     *
     * @param list<string> $ids among them, only the removed ones are erased
     */
    public function erase(array $ids): void
    {
        $removed = $this->transaction->run(fn(): array => $this->transaction->rowsForUpdate(
            "SELECT id, batch FROM stored_files WHERE state = 'removed' AND id IN (?)",
            $ids,
        ));
        $batches = array_combine(
            self::idsOf($removed),
            array_map(static fn(Row $row): string => $row->text('batch'), $removed),
        );
        $this->eraseInTurn(
            array_keys($batches),
            fn(string $id): bool => $this->eraseAll([$id], $batches[$id] ?? ''),
            fn(array $erased): int => $this->transaction->execute('DELETE FROM stored_files WHERE id IN (?)', $erased),
        );
    }

    /**
     * What was erased before the store stopped is forgotten too.
     *
     * @param list<string> $ids
     * @param Closure(string): bool $erase
     * @param Closure(list<string>): mixed $forget
     */
    private function eraseInTurn(array $ids, Closure $erase, Closure $forget): void
    {
        $isErased = [];
        // Otherwise a file that the store never erases would always come before the others.
        shuffle($ids);

        try {
            foreach ($ids as $id) {
                $isErased[$id] = $erase($id);
            }
        } finally {
            $erased = array_keys(array_filter($isErased));
            $this->transaction->run(static fn(): mixed => $erased === [] ? null : $forget($erased));
        }
    }

    /** @param list<string> $ids */
    private function eraseAll(array $ids, string $batch): bool
    {
        return self::isDone(fn() => array_walk(
            $ids,
            fn(string $id) => $this->fileStore->remove($batch, new FileId($id)),
        ));
    }

    /**
     * A file that the store refuses does not keep the others.
     *
     * @param Closure(): mixed $work
     * @throws FileStoreUnavailable at once: each other file would wait in turn
     */
    private static function isDone(Closure $work): bool
    {
        try {
            $work();

            return true;
        } catch (FileStoreUnavailable $error) {
            throw $error;
        } catch (Throwable $error) {
            Log::exception($error);

            return false;
        }
    }

    /** @param list<string> $ids */
    private function keep(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $sql = "UPDATE stored_files SET state = 'kept' WHERE state = 'added' AND id IN (?)";

        if ($this->transaction->execute($sql, $ids) !== count($ids)) {
            throw new FileNotFound();
        }
    }

    /**
     * @param list<string> $batches
     * @return list<string>
     */
    private function keptIn(array $batches): array
    {
        $sql = 'SELECT id, state FROM stored_files WHERE batch IN (?)';
        $rows = $batches === [] ? [] : $this->transaction->rowsForUpdate($sql, $batches);

        return self::idsOf(array_filter($rows, static fn(Row $row): bool => $row->text('state') !== 'added'));
    }

    /**
     * @param array<Row> $rows
     * @return list<string>
     */
    private static function idsOf(array $rows): array
    {
        return array_values(array_map(static fn(Row $row): string => $row->text('id'), $rows));
    }

    /** @param list<string> $batches */
    private function forget(array $batches): void
    {
        if ($batches !== []) {
            $this->transaction->execute("DELETE FROM stored_files WHERE state = 'added' AND batch IN (?)", $batches);
            $this->transaction->execute('DELETE FROM file_batches WHERE id IN (?)', $batches);
        }
    }
}
