<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\JsonTable;
use Orbel\Domain\Page;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\ReadOnlyDisk;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class JsonTableTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/orbel-table-' . bin2hex(random_bytes(4)) . '/rows.json';
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove(dirname($this->file));
    }

    #[Test]
    public function rowsWithTheSameSortValueFollowTheirId(): void
    {
        $table = new JsonTable($this->file);

        foreach (['b', 'a', 'b', 'b'] as $name) {
            $table->insert(['name' => $name]);
        }

        $ids = static fn(array $rows): array => array_column($rows, 'id');

        self::assertSame([1, 3, 4, 2], $ids($table->paginate(new Page(1, 20), ['sort' => '-name'])->records));
        self::assertSame([2, 1, 3, 4], $ids($table->paginate(new Page(1, 20), ['sort' => 'name'])->records));
        self::assertSame([4, 3, 2, 1], $ids($table->paginate(new Page(1, 20), ['sort' => '-id'])->records));
    }

    #[Test]
    public function itInsertsAndFindsRows(): void
    {
        $table = new JsonTable($this->file);

        self::assertSame(['id' => 1, 'name' => 'Ada'], $table->insert(['name' => 'Ada']));
        self::assertSame(['id' => 2, 'name' => 'Linus'], $table->insert(['id' => 9, 'name' => 'Linus']));
        self::assertSame(['id' => 2, 'name' => 'Linus'], $table->find(2));
    }

    #[Test]
    public function aDeletedRowIsGoneAndItsIdNeverComesBack(): void
    {
        $table = new JsonTable($this->file);
        $table->insertMany([['name' => 'Ada'], ['name' => 'Linus']]);

        self::assertTrue($table->delete(2));
        self::assertFalse($table->delete(2));
        self::assertNull($table->find(2));
        self::assertSame([], $table->findMany([2]));
        self::assertSame(1, $table->paginate(new Page(1, 20))->pages->total);
        // A deleted id is never given again, as with an auto-increment key in SQL.
        self::assertSame(['id' => 3, 'name' => 'Grace'], $table->insert(['name' => 'Grace']));
    }

    #[Test]
    public function itInsertsManyRowsWithTheNextIds(): void
    {
        $table = new JsonTable($this->file);
        $table->insert(['name' => 'Ada']);
        $table->delete(1);

        $table->insertMany([['name' => 'Linus'], ['id' => 9, 'name' => 'Grace']]);
        $table->insertMany([]);

        self::assertSame(
            [2 => ['id' => 2, 'name' => 'Linus'], 3 => ['id' => 3, 'name' => 'Grace']],
            $table->findMany([1, 2, 3]),
        );
    }

    #[Test]
    public function itsFileAndFolderAreReadableByTheirOwnerOnly(): void
    {
        $umask = umask(0o022);

        try {
            new JsonTable($this->file)->insert(['name' => 'Ada']);
        } finally {
            umask($umask);
        }

        self::assertSame(0o600, fileperms($this->file) & 0o777);
        self::assertSame(0o700, fileperms(dirname($this->file)) & 0o777);
    }

    #[Test]
    public function aTableWrittenReadableByOthersIsTightenedOnItsNextWrite(): void
    {
        mkdir(dirname($this->file), 0o700, true);
        file_put_contents($this->file, '{}');
        chmod($this->file, 0o644);

        new JsonTable($this->file)->insert(['name' => 'Ada']);

        self::assertSame(0o600, fileperms($this->file) & 0o777);
    }

    #[Test]
    public function concurrentWritersNeverLoseARow(): void
    {
        $code = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            $table = new Orbel\Data\JsonTable($argv[2]);
            for ($i = 0; $i < 25; ++$i) {
                $table->insert(['name' => 'row']);
                $table->paginate(new Orbel\Domain\Page());
            }
            PHP;
        $command = [PHP_BINARY, '-r', $code, dirname(__DIR__, 3), $this->file];
        $workers = array_map(static fn(): mixed => proc_open($command, [], $pipes), range(1, 4));

        foreach ($workers as $worker) {
            self::assertIsResource($worker);
            self::assertSame(0, proc_close($worker));
        }

        self::assertSame(100, new JsonTable($this->file)->paginate(new Page())->pages->total);
        self::assertSame(['id' => 101, 'name' => 'last'], new JsonTable($this->file)->insert(['name' => 'last']));
    }

    #[Test]
    public function itStartsEmptyWithoutAFile(): void
    {
        $table = new JsonTable($this->file);

        self::assertNull($table->find(1));
    }

    #[Test]
    public function aFolderThatCannotBeCreatedIsReported(): void
    {
        mkdir(dirname($this->file));
        touch(dirname($this->file) . '/data');
        $table = new JsonTable(dirname($this->file) . '/data/rows.json');

        try {
            $this->expectExceptionObject(
                new FilesystemException(
                    sprintf('Cannot create the folder "%s": mkdir(): File exists', dirname($this->file) . '/data'),
                ),
            );
            $table->insert(['name' => 'Ada']);
        } finally {
            unlink(dirname($this->file) . '/data');
            rmdir(dirname($this->file));
        }
    }

    #[Test]
    public function aTableThatCannotBeOpenedIsReported(): void
    {
        mkdir($this->file, recursive: true);

        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot replace "%s": ', $this->file));
        new JsonTable($this->file)->insert(['name' => 'Ada']);
    }

    #[Test]
    public function aTableThatCannotBeWrittenIsReported(): void
    {
        stream_wrapper_register(ReadOnlyDisk::SCHEME, ReadOnlyDisk::class);

        try {
            $this->expectException(FilesystemException::class);
            $this->expectExceptionMessageMatches(
                '~^Cannot write "readonly-disk://data/rows\.json\.[0-9a-f]{8}\.tmp": 0 of \d+ bytes were written$~',
            );
            new JsonTable(ReadOnlyDisk::SCHEME . '://data/rows.json')->insert(['name' => 'Ada']);
        } finally {
            stream_wrapper_unregister(ReadOnlyDisk::SCHEME);
        }
    }

    #[Test]
    public function aTableWhoseFolderRefusesANewFileKeepsItsRows(): void
    {
        // Run as a user other than root: the superuser writes in any folder.
        $table = new JsonTable($this->file);
        $table->insert(['name' => 'Ada']);
        chmod(dirname($this->file), 0o500);

        $this->expectException(FilesystemException::class);

        try {
            $table->insert(['name' => 'Grace']);
        } finally {
            $this->assertOnlyAdaIsStored($table);
        }
    }

    /**
     * Gives the folder of the table its mode back, then checks the table holds Ada alone and no temporary file.
     */
    private function assertOnlyAdaIsStored(JsonTable $table): void
    {
        chmod(dirname($this->file), 0o700);
        self::assertSame([1 => ['id' => 1, 'name' => 'Ada']], $table->findMany([1, 2]));
        self::assertSame([], glob($this->file . '.*.tmp'));
    }
}
