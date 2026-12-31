<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Filesystem;

use Orbel\Domain\FileId;
use Orbel\Files\Filesystem\LocalFileStore;
use Orbel\Files\TemporaryFile;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LocalFileStoreTest extends TestCase
{
    private string $folder = '';

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/files_' . bin2hex(random_bytes(8));
    }

    #[Override]
    protected function tearDown(): void
    {
        array_map(unlink(...), $this->paths('/*/*/*'));
        array_map(rmdir(...), [...$this->paths('/*/*'), ...$this->paths('/*'), ...$this->paths('')]);
    }

    /** @return list<string> */
    private function paths(string $pattern): array
    {
        $paths = glob($this->folder . $pattern);

        return $paths === false ? [] : $paths;
    }

    public function testStoresAFileThatOnlyThisServerReads(): void
    {
        $id = new FileId('f1');

        new LocalFileStore($this->folder)->put('batch-7a', $id, self::content('Paid'));

        self::assertStringEqualsFile("{$this->folder}/7a/batch-7a/f1", 'Paid');
        self::assertSame(0o700, fileperms("{$this->folder}/7a/batch-7a") & 0o777);
    }

    public function testReadsAFileAgain(): void
    {
        $fileStore = new LocalFileStore($this->folder);
        $fileStore->put('batch-7a', new FileId('f1'), self::content('Paid'));

        self::assertSame(['Paid'], iterator_to_array($fileStore->read('batch-7a', new FileId('f1'))));
    }

    public function testSaysAtOnceThatAFileIsMissing(): void
    {
        set_error_handler(static fn(): bool => true, E_WARNING);
        $this->expectExceptionObject(new RuntimeException('A stored file is missing.'));

        try {
            new LocalFileStore($this->folder)->read('batch-7a', new FileId('f1'));
        } finally {
            restore_error_handler();
        }
    }

    public function testSaysThatTheDiskDoesNotReadAFile(): void
    {
        mkdir("{$this->folder}/7a/batch-7a/f1", recursive: true);
        $this->expectExceptionObject(new RuntimeException('The disk stopped in the middle of a file.'));
        set_error_handler(static fn(): bool => true, E_NOTICE);

        try {
            iterator_to_array(new LocalFileStore($this->folder)->read('batch-7a', new FileId('f1')));
        } finally {
            restore_error_handler();
            rmdir("{$this->folder}/7a/batch-7a/f1");
        }
    }

    public function testFindsTheFilesOfABatchWithoutTheDatabase(): void
    {
        $fileStore = new LocalFileStore($this->folder);
        array_map(
            static fn(string $id) => $fileStore->put('batch-7a', new FileId($id), self::content('Paid')),
            ['f1', 'f2'],
        );

        self::assertSame(['f1', 'f2'], array_column($fileStore->list('batch-7a'), 'value'));
        self::assertSame([], $fileStore->list('batch-7b'));
    }

    public function testRemovesAFileThenItsEmptyFolder(): void
    {
        $fileStore = new LocalFileStore($this->folder);
        $fileStore->put('batch-7a', new FileId('f1'), self::content('Paid'));
        $fileStore->put('batch-7a', new FileId('f2'), self::content('Paid'));

        $fileStore->remove('batch-7a', new FileId('f1'));
        self::assertSame(['f2'], array_column($fileStore->list('batch-7a'), 'value'));

        $fileStore->remove('batch-7a', new FileId('f2'));
        self::assertDirectoryDoesNotExist("{$this->folder}/7a/batch-7a");
    }

    public function testRemovesAFileThatIsNotThereAnyMore(): void
    {
        $fileStore = new LocalFileStore($this->folder);

        $fileStore->remove('batch-7a', new FileId('f1'));

        self::assertSame([], $fileStore->list('batch-7a'));
    }

    public function testNeverWritesOverAFile(): void
    {
        $fileStore = new LocalFileStore($this->folder);
        $fileStore->put('batch-7a', new FileId('f1'), self::content('Paid'));

        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            $fileStore->put('batch-7a', new FileId('f1'), self::content('Unpaid'));
            self::fail('It wrote over the first one.');
        } catch (RuntimeException) {
            self::assertStringEqualsFile("{$this->folder}/7a/batch-7a/f1", 'Paid');
        } finally {
            restore_error_handler();
        }
    }

    public function testSaysThatItCannotMakeAFolder(): void
    {
        set_error_handler(static fn(): bool => true, E_WARNING);
        $this->expectExceptionObject(new RuntimeException('The folder of the files cannot be made.'));

        try {
            new LocalFileStore('/dev/null')->put('batch-7a', new FileId('f1'), self::content('Paid'));
        } finally {
            restore_error_handler();
        }
    }

    public function testSaysThatItCannotEraseAFile(): void
    {
        set_error_handler(static fn(): bool => true, E_WARNING);
        $this->expectExceptionObject(new RuntimeException('A stored file cannot be erased.'));

        try {
            // Its two folders are parents here, so it reaches a file that Linux never erases.
            new LocalFileStore('/proc/self/attr')->remove('..', new FileId('version'));
        } finally {
            restore_error_handler();
        }
    }

    private static function content(string $text): TemporaryFile
    {
        $file = TemporaryFile::open();
        $file->write($text);

        return $file;
    }
}
