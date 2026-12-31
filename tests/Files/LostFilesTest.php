<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use Orbel\Domain\FileId;
use Orbel\Files\FileStore;
use Orbel\Files\LostFiles;
use Orbel\Files\ReceivedFile;
use Orbel\Files\StoredFiles;
use Orbel\Files\TemporaryFile;
use Orbel\Files\UploadedFile;
use Orbel\Observability\Metrics;
use Orbel\Persistence\Connection;
use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement;
use Orbel\Persistence\Transaction;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Prometheus\MetricFamilySamples;
use Prometheus\Sample;
use RuntimeException;

final class LostFilesTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testErasesWhatAnActionRemoved(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $removed = self::store($base, 'removed')->file->id->value;
        self::store($base, 'kept');
        $base->transaction->run(static fn() => $base->files->follow([], [$removed]));
        $base->transaction->run(static fn() => $base->files->remove([$removed]));

        self::assertFalse(new LostFiles($base->files)->removeBatch($base->transaction));

        self::assertSame(['kept'], self::contents($base));
    }

    #[TestWith(['23 hours 59 minutes', 1], 'a little before')]
    #[TestWith(['24 hours', 0], 'after')]
    public function testErasesAfterADayWhatASuddenStopLeft(string $age, int $left): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::store($base, 'lost');
        $base->transaction->run(static fn(): int => $base->transaction->execute(
            'UPDATE file_batches SET close_at = ?',
            $base->transaction->currentTime()->modify('+24 hours')->modify("-{$age}"),
        ));

        new LostFiles($base->files)->removeBatch($base->transaction);

        self::assertCount($left, self::contents($base));
    }

    public function testGoesOnAfterTheFilesThatTheDiskRefuses(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $refused = self::removed($base, 100);
        self::removed($base, 5);
        $logs = Reader::ofTheLogs();
        $lost = new LostFiles(new StoredFiles($base->transaction, self::storeThatRefuses($refused)));

        self::assertSame([true, false], [
            $lost->removeBatch($base->transaction),
            $lost->removeBatch($base->transaction),
        ]);

        self::assertSame($refused, self::known($base));
        self::assertStringContainsString('This file is locked.', $logs->text());
    }

    public function testClosesTheOtherBatchesWhenTheDiskDoesNotShowOne(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::store($base, 'lost');
        self::store($base, 'lost too');
        $base->transaction->run(static fn(): int => $base->transaction->execute(
            'UPDATE file_batches SET close_at = ?',
            $base->transaction->currentTime(),
        ));
        $fileStore = self::createStub(FileStore::class);
        $fileStore->method('list')->willReturnOnConsecutiveCalls(
            self::throwException(new RuntimeException('Broken.')),
            [],
        );
        Reader::ofTheLogs();

        new LostFiles(new StoredFiles($base->transaction, $fileStore))->removeBatch($base->transaction);

        self::assertCount(1, self::known($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAsksAsManyQueriesForManyFiles(string $server): void
    {
        self::assertSame(self::queriesFor(3, $server), self::queriesFor(50, $server));
    }

    private static function queriesFor(int $files, string $server): int
    {
        $base = TestDatabase::withCrates($server);
        self::removed($base, $files);
        array_map(static fn(): ReceivedFile => self::store($base, 'lost'), range(1, $files));
        $base->transaction->run(static fn(): int => $base->transaction->execute(
            'UPDATE file_batches SET close_at = ?',
            $base->transaction->currentTime(),
        ));
        $metrics = Metrics::empty();
        $engine = DatabaseUrl::engine('DATABASE_URL', $base->address, []);
        $transaction = new Transaction(new Connection($engine, $metrics));

        new LostFiles(new StoredFiles($transaction, $base->fileStore))->removeBatch($transaction);

        self::assertSame([], self::known($base));

        return self::statements($metrics);
    }

    private static function statements(Metrics $metrics): int
    {
        $samples = array_merge(...array_map(
            static fn(MetricFamilySamples $family): array => $family->getSamples(),
            $metrics->samples(),
        ));
        $counts = array_filter(
            $samples,
            static fn(Sample $sample): bool => $sample->getName() === 'db_client_operation_duration_seconds_count',
        );

        return array_sum(array_map(static fn(Sample $sample): int => (int) $sample->getValue(), $counts));
    }

    /** @param list<string> $refused */
    private static function storeThatRefuses(array $refused): FileStore
    {
        $fileStore = self::createStub(FileStore::class);
        $fileStore->method('remove')->willReturnCallback(
            static function (string $batch, FileId $id) use ($refused): void {
                if (in_array($id->value, $refused, true)) {
                    throw new RuntimeException('This file is locked.');
                }
            },
        );

        return $fileStore;
    }

    /** @return list<string> */
    private static function removed(TestDatabase $base, int $count): array
    {
        $ids = array_map(static fn(): string => self::store($base, 'removed')->file->id->value, range(1, $count));
        $base->transaction->run(static fn() => $base->files->remove($ids));
        sort($ids);

        return $ids;
    }

    /** @return list<string> the files that the database knows */
    private static function known(TestDatabase $base): array
    {
        $rows = $base->readSide->rows(Statement::of('SELECT id FROM stored_files ORDER BY id', []));

        return array_map(static fn(Row $row): string => $row->text('id'), $rows);
    }

    public function testSaysThatOthersMayBeLeft(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::removed($base, 101);
        $lost = new LostFiles($base->files);

        self::assertTrue($lost->removeBatch($base->transaction));
        self::assertFalse($lost->removeBatch($base->transaction));
        self::assertSame([], self::contents($base));
    }

    private static function store(TestDatabase $base, string $text): ReceivedFile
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
    private static function contents(TestDatabase $base): array
    {
        return array_values(array_map(
            static fn(TemporaryFile $file): string => (string) stream_get_contents($file->stream, offset: 0),
            array_merge(...array_values($base->fileStore->files)),
        ));
    }
}
