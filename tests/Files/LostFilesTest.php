<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use Orbel\Domain\FileId;
use Orbel\Files\FileStore;
use Orbel\Files\FileStoreUnavailable;
use Orbel\Files\LostFiles;
use Orbel\Files\ReceivedFile;
use Orbel\Files\StoredFiles;
use Orbel\Files\TemporaryFile;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Transaction\Transaction;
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
        $removed = LeftFiles::store($base, 'removed')->file->id->value;
        LeftFiles::store($base, 'kept');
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
        LeftFiles::store($base, 'lost');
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
        $refused = LeftFiles::removed($base, 100);
        LeftFiles::removed($base, 5);
        $logs = Reader::ofTheLogs();
        $lost = new LostFiles(new StoredFiles($base->transaction, self::storeThatRefuses($refused)));

        self::assertSame([true, false], [
            $lost->removeBatch($base->transaction),
            $lost->removeBatch($base->transaction),
        ]);

        self::assertSame($refused, LeftFiles::known($base));
        self::assertStringContainsString('This file is locked.', $logs->text());
    }

    public function testClosesTheOtherBatchesWhenTheDiskDoesNotShowOne(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        LeftFiles::store($base, 'lost');
        LeftFiles::store($base, 'lost too');
        LeftFiles::makeEachBatchDue($base);
        $fileStore = self::createStub(FileStore::class);
        $fileStore->method('list')->willReturnOnConsecutiveCalls(
            self::throwException(new RuntimeException('Broken.')),
            [],
        );
        Reader::ofTheLogs();

        new LostFiles(new StoredFiles($base->transaction, $fileStore))->removeBatch($base->transaction);

        self::assertCount(1, LeftFiles::known($base));
    }

    public function testTriesAgainSoonWhenTheStoreIsDown(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        LeftFiles::removed($base, 3);
        $down = $this->createMock(FileStore::class);
        $down->expects($this->once())->method('remove')->willThrowException(new FileStoreUnavailable('S3 is down.'));

        self::cleanDuringAnOutage(new LostFiles(new StoredFiles($base->transaction, $down)), $base);
        new LostFiles($base->files)->removeBatch($base->transaction);

        self::assertSame([], LeftFiles::known($base));
    }

    public function testErasesTheOthersWhenTheStoreNeverErasesOne(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $stuck = LeftFiles::removed($base, 5)[0] ?? '';
        $store = self::storeThatRefuses([$stuck], new FileStoreUnavailable('S3 is down.'));
        $lost = new LostFiles(new StoredFiles($base->transaction, $store));

        for ($cleaning = 0; $cleaning < 100 && count(LeftFiles::known($base)) > 1; ++$cleaning) {
            self::cleanDuringAnOutage($lost, $base);
        }

        self::assertSame([$stuck], LeftFiles::known($base));
    }

    public function testClosesTheOtherBatchesWhenTheStoreNeverListsOne(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        array_map(static fn(): ReceivedFile => LeftFiles::store($base, 'lost'), range(1, 5));
        LeftFiles::makeEachBatchDue($base);
        $stuck = array_key_first($base->fileStore->files);
        $store = self::createStub(FileStore::class);
        $store->method('list')->willReturnCallback(
            static fn(string $batch): array => $batch === $stuck ? throw new FileStoreUnavailable('S3 is down.') : [],
        );
        $lost = new LostFiles(new StoredFiles($base->transaction, $store));

        for ($cleaning = 0; $cleaning < 100 && count(LeftFiles::known($base)) > 1; ++$cleaning) {
            self::cleanDuringAnOutage($lost, $base);
        }

        self::assertCount(1, LeftFiles::known($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAsksAsManyQueriesForManyFiles(string $server): void
    {
        self::assertSame(self::queriesFor(3, $server), self::queriesFor(50, $server));
    }

    private static function cleanDuringAnOutage(LostFiles $lost, TestDatabase $base): void
    {
        try {
            $lost->removeBatch($base->transaction);
            self::fail('The outage is hidden.');
        } catch (FileStoreUnavailable $error) {
            self::assertSame('S3 is down.', $error->getMessage());
        }
    }

    private static function queriesFor(int $files, string $server): int
    {
        $base = TestDatabase::withCrates($server);
        LeftFiles::removed($base, $files);
        array_map(static fn(): ReceivedFile => LeftFiles::store($base, 'lost'), range(1, $files));
        LeftFiles::makeEachBatchDue($base);
        $metrics = Metrics::empty();
        $engine = DatabaseUrl::engine('DATABASE_URL', $base->address, []);
        $transaction = new Transaction(new Connection($engine, $metrics));

        new LostFiles(new StoredFiles($transaction, $base->fileStore))->removeBatch($transaction);

        self::assertSame([], LeftFiles::known($base));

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
    private static function storeThatRefuses(
        array $refused,
        RuntimeException $error = new RuntimeException('This file is locked.'),
    ): FileStore {
        $fileStore = self::createStub(FileStore::class);
        $fileStore->method('remove')->willReturnCallback(
            static function (string $batch, FileId $id) use ($refused, $error): void {
                if (in_array($id->value, $refused, true)) {
                    throw $error;
                }
            },
        );

        return $fileStore;
    }

    public function testSaysThatOthersMayBeLeft(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        LeftFiles::removed($base, 101);
        $lost = new LostFiles($base->files);

        self::assertTrue($lost->removeBatch($base->transaction));
        self::assertFalse($lost->removeBatch($base->transaction));
        self::assertSame([], self::contents($base));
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
