<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use Orbel\Domain\FileId;
use Orbel\Files\ReceivedFile;
use Orbel\Files\TemporaryFile;
use Orbel\Files\UploadedFile;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;

/** What an action or a sudden stop leaves in a database. */
final class LeftFiles
{
    public static function store(TestDatabase $base, string $text): ReceivedFile
    {
        $content = TemporaryFile::open();
        $content->write($text);
        $received = new ReceivedFile(UploadedFile::of('note.txt', 'text/plain', $content->size()), $content);
        $batch = FileId::new()->value;
        $base->files->open($batch, [$received->file]);
        $base->files->put($batch, $received);

        return $received;
    }

    /** @return list<string> */
    public static function removed(TestDatabase $base, int $count): array
    {
        $ids = array_map(static fn(): string => self::store($base, 'removed')->file->id->value, range(1, $count));
        $base->transaction->run(static fn() => $base->files->remove($ids));
        sort($ids);

        return $ids;
    }

    public static function makeEachBatchDue(TestDatabase $base): void
    {
        $base->transaction->run(static fn(): int => $base->transaction->execute(
            'UPDATE file_batches SET close_at = ?',
            $base->transaction->currentTime(),
        ));
    }

    /** @return list<string> the files that the database knows */
    public static function known(TestDatabase $base): array
    {
        $rows = $base->readSide->rows(Statement::of('SELECT id FROM stored_files ORDER BY id', []));

        return array_map(static fn(Row $row): string => $row->text('id'), $rows);
    }
}
