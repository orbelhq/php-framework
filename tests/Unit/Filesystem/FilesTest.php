<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Filesystem;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Tests\Fixtures\FailingStream;
use Override;
use PHPUnit\Framework\TestCase;

final class FilesTest extends TestCase
{
    private const string STREAM = FailingStream::PROTOCOL . '://file';

    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-files-' . bin2hex(random_bytes(4));
        mkdir($this->folder);
        FailingStream::register();
    }

    #[Override]
    protected function tearDown(): void
    {
        FailingStream::unregister();
        Files::removeTree($this->folder);
    }

    public function testAFolderIsCreatedWithItsParentsAndAnExistingOneIsKept(): void
    {
        Files::directory($this->folder . '/a/b', Files::PRIVATE_FOLDER);
        Files::directory($this->folder . '/a/b', Files::PRIVATE_FOLDER);

        self::assertDirectoryExists($this->folder . '/a/b');
        self::assertSame(0o700, fileperms($this->folder . '/a/b') & 0o777);
    }

    public function testAnOpenedFileTakesItsModeEvenWhenItExists(): void
    {
        file_put_contents($this->folder . '/old', 'x');
        chmod($this->folder . '/old', 0o644);
        Files::open($this->folder . '/old', Files::PRIVATE_FILE)->close();
        Files::open($this->folder . '/new', Files::PRIVATE_FILE)->close();

        self::assertSame(0o600, fileperms($this->folder . '/old') & 0o777);
        self::assertSame(0o600, fileperms($this->folder . '/new') & 0o777);
        self::assertSame('x', Files::read($this->folder . '/old'));
    }

    public function testAFileThatHasItsModeIsOpenedWithoutChangingIt(): void
    {
        FailingStream::$refusesMode = true;

        self::assertSame(self::STREAM, Files::open(self::STREAM, Files::PRIVATE_FILE)->path);
    }

    public function testAFileWhoseModeCannotBeChangedIsReported(): void
    {
        FailingStream::$refusesMode = true;
        FailingStream::$mode = 0o644;

        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot set the mode of "%s": ', self::STREAM));
        Files::open(self::STREAM, Files::PRIVATE_FILE);
    }

    public function testAWrittenFileTakesTheModeOfTheUmask(): void
    {
        $umask = umask(0o027);

        try {
            Files::write($this->folder . '/class', 'code');
        } finally {
            umask($umask);
        }

        self::assertSame(0o640, fileperms($this->folder . '/class') & 0o777);
    }

    public function testAMissingFileIsNoContentsAndNoHandle(): void
    {
        self::assertNull(Files::read($this->folder . '/missing'));
        self::assertNull(Files::openToRead($this->folder . '/missing'));
    }

    public function testAFileDeletedByAnotherProcessIsMissing(): void
    {
        $file = $this->deletedBehindTheStatCache();

        self::assertNull(Files::read($file));
    }

    public function testAFileDeletedByAnotherProcessIsRemovedWithoutError(): void
    {
        $file = $this->deletedBehindTheStatCache();
        Files::remove($file);

        self::assertFileDoesNotExist($file);
    }

    public function testAFileDeletedWhileItOpensIsMissing(): void
    {
        FailingStream::$deletesOnOpen = true;

        self::assertNull(Files::read(self::STREAM));
    }

    public function testAFileThatExistsAndCannotBeOpenedIsReported(): void
    {
        FailingStream::$refusesToOpen = true;

        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot open "%s": fopen(%1$s): Failed to open stream', self::STREAM));
        Files::openToRead(self::STREAM);
    }

    public function testALockThatCannotBeTakenIsReported(): void
    {
        $file = Files::openToRead(self::STREAM);
        self::assertNotNull($file);

        $this->expectExceptionObject(new FilesystemException(sprintf('Cannot lock "%s": it failed', self::STREAM)));
        $file->lock(LOCK_EX);
    }

    public function testAShortWriteIsReported(): void
    {
        $file = Files::open(self::STREAM, Files::PRIVATE_FILE);

        $this->expectExceptionObject(new FilesystemException(
            sprintf('Cannot write "%s": 4 of 5 bytes were written', self::STREAM),
        ));
        $file->write('table');
    }

    public function testAReplacedFileHasItsModeAndLeavesNoTemporaryFile(): void
    {
        Files::replace($this->folder . '/entry', 'one', Files::PRIVATE_FILE);
        Files::replace($this->folder . '/entry', 'two', Files::PRIVATE_FILE);

        self::assertSame('two', Files::read($this->folder . '/entry'));
        self::assertSame(0o600, fileperms($this->folder . '/entry') & 0o777);
        self::assertSame([$this->folder . '/entry'], Files::matching($this->folder . '/*'));
    }

    public function testAFailedReplaceLeavesNoTemporaryFile(): void
    {
        mkdir($this->folder . '/entry/inside', recursive: true);

        try {
            Files::replace($this->folder . '/entry', 'one', Files::PRIVATE_FILE);
            self::fail('A folder cannot be replaced by a file.');
        } catch (FilesystemException $error) {
            $start = sprintf('Cannot replace "%s/entry": rename(', $this->folder);
            self::assertStringStartsWith($start, $error->getMessage());
        }

        self::assertSame([$this->folder . '/entry'], Files::matching($this->folder . '/*'));
    }

    public function testRemovingAMissingFileIsNotAnError(): void
    {
        Files::write($this->folder . '/gone', 'x');
        Files::remove($this->folder . '/gone');
        Files::remove($this->folder . '/gone');

        self::assertFileDoesNotExist($this->folder . '/gone');
    }

    public function testAFileThatCannotBeRemovedIsReported(): void
    {
        mkdir($this->folder . '/folder');

        $this->expectExceptionObject(new FilesystemException(
            sprintf('Cannot delete "%s/folder": unlink(%s/folder): Is a directory', $this->folder, $this->folder),
        ));
        Files::remove($this->folder . '/folder');
    }

    public function testATreeIsRemovedWithoutFollowingALinkedFolder(): void
    {
        mkdir($this->folder . '/kept');
        Files::write($this->folder . '/kept/file', 'x');
        mkdir($this->folder . '/tree/a/b', recursive: true);
        Files::write($this->folder . '/tree/a/b/file', 'x');
        Files::write($this->folder . '/tree/file', 'x');
        symlink($this->folder . '/kept', $this->folder . '/tree/link');

        Files::removeTree($this->folder . '/tree');
        Files::removeTree($this->folder . '/kept/file');
        Files::removeTree($this->folder . '/missing');

        self::assertSame([$this->folder . '/kept'], Files::matching($this->folder . '/*'));
        self::assertSame([], Files::matching($this->folder . '/kept/*'));
    }

    public function testAFolderBehindAFileIsReported(): void
    {
        touch($this->folder . '/file');

        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot create the folder "%s/file/sub": ', $this->folder));
        Files::directory($this->folder . '/file/sub', Files::PROJECT_FOLDER);
    }

    public function testACopyCreatesTheFolderOfItsTarget(): void
    {
        Files::write($this->folder . '/skill', 'text');
        Files::copy($this->folder . '/skill', $this->folder . '/agents/skill');

        self::assertSame('text', Files::contents($this->folder . '/agents/skill'));
    }

    public function testACopyOfAMissingFileIsReported(): void
    {
        $from = $this->folder . '/missing';
        $to = $this->folder . '/target';

        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot copy "%s" to "%s": ', $from, $to));
        Files::copy($from, $to);
    }

    public function testTheContentsOfAMissingFileAreReported(): void
    {
        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot read "%s/missing": ', $this->folder));
        Files::contents($this->folder . '/missing');
    }

    public function testLinesAreAppended(): void
    {
        Files::append($this->folder . '/log', "one\n");
        Files::append($this->folder . '/log', "two\n");

        self::assertSame("one\ntwo\n", Files::contents($this->folder . '/log'));
    }

    /**
     * A file that another process deleted after PHP noted it in its stat cache.
     */
    private function deletedBehindTheStatCache(): string
    {
        $file = $this->folder . '/entry';
        Files::write($file, 'x');
        self::assertFileExists($file);
        exec('rm ' . escapeshellarg($file));

        return $file;
    }
}
