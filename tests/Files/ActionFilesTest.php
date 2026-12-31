<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use Closure;
use LogicException;
use Orbel\Console\RunAction;
use Orbel\Domain\FileId;
use Orbel\Files\ActionFiles;
use Orbel\Files\FileContent;
use Orbel\Files\FileStore;
use Orbel\Files\FileStoreUnavailable;
use Orbel\Files\StoredFiles;
use Orbel\Files\TemporaryFile;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Statement\Statement;
use Orbel\Routing\RouteTransaction;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Paperwork\Documents\Application\AddReport;
use Paperwork\Documents\Domain\DocumentRepository;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ActionFilesTest extends TestCase
{
    #[TestWith(['refused', 409], 'a refusal')]
    #[TestWith(['failed', 500], 'a failure')]
    public function testErasesTheFilesOfAnActionThatDoesNotSucceed(string $outcome, int $status): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));

        $uploaded = $site->upload('POST /v1/documents', DocumentSite::form(DocumentSite::PDF, $outcome));
        $made = $site->call('POST /v1/reports', "{\"content\":\"day,total\",\"outcome\":\"{$outcome}\"}");

        self::assertSame([$status, $status], [$uploaded->status, $made->status]);
        self::assertSame([[], [], []], [$site->contents(), $site->states(), $site->batches()]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testErasesWhatEachTryOfAnActionMade(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $files = $base->actionFiles->of(AddReport::class);
        $tries = 0;

        $id = $base->actionFiles->during(AddReport::class, [], static fn(): string => $base->transaction->run(
            static function () use ($base, $files, &$tries): string {
                $id = $files->add(new FileContent('report.csv', 'text/csv', 'day,total'))->value;
                $base->files->follow([], [$id]);

                return ++$tries === 2 ? $id : throw self::error(Failure::Deadlock);
            },
        ));

        self::assertSame([$id], array_keys(self::stored($base)));
    }

    public function testLeavesTheFilesToTheCleaningWhenNobodyKnowsHowTheActionEnded(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        try {
            self::addDuring($base->actionFiles, $base, static function (): never {
                throw self::error(Failure::CommitUnknown);
            });
            self::fail('The error is hidden.');
        } catch (DatabaseError) {
            self::assertCount(1, self::stored($base));
        }

        $this->expectException(LogicException::class);
        $base->actionFiles->of(AddReport::class)->add(new FileContent('report.csv', 'text/csv', 'day,total'));
    }

    public function testAnswersWhenItCannotEraseAFile(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $fileStore = self::createStub(FileStore::class);
        $fileStore->method('remove')->willThrowException(new RuntimeException('The disk is read-only.'));
        $files = new ActionFiles(new StoredFiles($base->transaction, $fileStore));
        $logs = Reader::ofTheLogs();

        self::assertSame('done', self::addDuring($files, $base, static fn(): string => 'done'));
        self::assertStringContainsString('The disk is read-only.', $logs->text());
        self::assertCount(1, $base->readSide->rows(Statement::of('SELECT id FROM file_batches', [])));
    }

    public function testAnswersWhenTheDatabaseFailsAfterTheAction(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $logs = Reader::ofTheLogs();

        $answer = self::addDuring($base->actionFiles, $base, static function () use ($base): string {
            $base->prepare('DROP TABLE stored_files');

            return 'done';
        });

        self::assertSame('done', $answer);
        self::assertStringContainsString('"event.name":"exception"', $logs->text());
    }

    public function testErasesAFileThatTheDiskDidNotFinish(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $erased = [];
        $fileStore = self::createStub(FileStore::class);
        $fileStore->method('put')->willThrowException(new RuntimeException('The disk is full.'));
        $fileStore->method('remove')->willReturnCallback(
            static function (string $batch, FileId $id) use (&$erased): void {
                $erased[] = $id->value;
            },
        );
        $actions = new ActionFiles(new StoredFiles($base->transaction, $fileStore));

        try {
            self::addDuring($actions, $base, static fn(): string => 'done');
            self::fail('The error is hidden.');
        } catch (RuntimeException $error) {
            self::assertSame(['The disk is full.', 1], [$error->getMessage(), count($erased)]);
        }
    }

    public function testDoesNotCallAgainAStoreThatIsDown(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $down = $this->createMock(FileStore::class);
        $down->method('put')->willThrowException(new FileStoreUnavailable('S3 is down.'));
        $down->expects(self::never())->method('remove');

        $this->expectExceptionObject(new FileStoreUnavailable('S3 is down.'));

        self::addDuring(
            new ActionFiles(new StoredFiles($base->transaction, $down)),
            $base,
            static fn(): string => 'done',
        );
    }

    public function testErasesTheFileThatAJobGivesToNoAggregate(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $files = $base->actionFiles->of(SellBread::class);
        $during = 0;
        $workshop = Workshop::selling($base, static function () use ($base, $files, &$during): void {
            $files->add(new FileContent('receipt.txt', 'text/plain', 'Paid'));
            $during = count(self::stored($base));
        });
        $workshop->record('b1');

        self::assertTrue($workshop->work());

        self::assertSame([1, []], [$during, self::stored($base)]);
    }

    public function testErasesTheFileOfAnActionRunAtTheTerminalThatSavesNothing(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $during = 0;
        $documents = self::createStub(DocumentRepository::class);
        $documents->method('save')->willReturnCallback(static function () use ($base, &$during): void {
            $during = count(self::stored($base));
        });
        $action = new AddReport($documents, $base->actionFiles->of(AddReport::class));
        $transaction = new RouteTransaction($base->transaction, $base->readSide);

        new RunAction(static fn(): object => $action, [], $transaction, $base->actionFiles, new MovingClock())
            ->run(['AddReport', 'content=day,total'], static function (): void {});

        self::assertSame([1, []], [$during, self::stored($base)]);
    }

    /** @return array<string, TemporaryFile> by identifier */
    private static function stored(TestDatabase $base): array
    {
        return array_merge(...array_values($base->fileStore->files));
    }

    public function testRefusesAFileOutsideOfAnAction(): void
    {
        $files = TestDatabase::withCrates('sqlite:')->actionFiles->of(AddReport::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Only an action adds a file');

        $files->add(new FileContent('report.csv', 'text/csv', 'day,total'));
    }

    private static function error(Failure $failure): DatabaseError
    {
        return new DatabaseError($failure, new SqlError('HY000', 'It failed.'), 'COMMIT');
    }

    /**
     * @param Closure(): string $end
     * @return string what the action returns
     */
    private static function addDuring(ActionFiles $actions, TestDatabase $base, Closure $end): string
    {
        $files = $actions->of(AddReport::class);

        return $actions->during(AddReport::class, [], static function () use ($base, $files, $end): string {
            $content = new FileContent('report.csv', 'text/csv', 'day,total');
            $base->transaction->run(static fn(): string => $files->add($content)->value);

            return $end();
        });
    }
}
