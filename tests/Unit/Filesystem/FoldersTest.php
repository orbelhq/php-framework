<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Filesystem;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

final class FoldersTest extends TestCase
{
    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-folders-' . bin2hex(random_bytes(4));
        mkdir($this->folder);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    public function testAFolderIsCreatedWithItsParentsAndAnExistingOneIsKept(): void
    {
        Folders::create($this->folder . '/a/b', Folders::PRIVATE_FOLDER);
        Folders::create($this->folder . '/a/b', Folders::PRIVATE_FOLDER);

        self::assertDirectoryExists($this->folder . '/a/b');
        self::assertSame(0o700, fileperms($this->folder . '/a/b') & 0o777);
    }

    public function testATreeIsRemovedWithoutFollowingALinkedFolder(): void
    {
        $this->treeWithALinkToAnotherFolder();

        Folders::remove($this->folder . '/tree');
        Folders::remove($this->folder . '/kept/file');
        Folders::remove($this->folder . '/missing');

        self::assertSame([$this->folder . '/kept'], Files::matching($this->folder . '/*'));
        self::assertSame([], Files::matching($this->folder . '/kept/*'));
    }

    public function testAFolderBehindAFileIsReported(): void
    {
        touch($this->folder . '/file');

        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot create the folder "%s/file/sub": ', $this->folder));
        Folders::create($this->folder . '/file/sub', Folders::PROJECT_FOLDER);
    }

    public function testTheFilesOfAFolderAreListedSortedWithoutFollowingALinkedFolder(): void
    {
        mkdir($this->folder . '/other');
        Files::write($this->folder . '/other/hidden', 'x');
        mkdir($this->folder . '/tree/b', recursive: true);
        Files::write($this->folder . '/tree/b/file', 'x');
        Files::write($this->folder . '/tree/a', 'x');
        symlink($this->folder . '/other', $this->folder . '/tree/linked');
        symlink($this->folder . '/tree/a', $this->folder . '/tree/c');

        self::assertSame(['a', 'b/file', 'c'], Folders::files($this->folder . '/tree'));
    }

    public function testTheLinksToAFolderAreListedWithoutBeingFollowed(): void
    {
        mkdir($this->folder . '/other/inner', recursive: true);
        symlink($this->folder . '/other', $this->folder . '/other/inner/back');
        mkdir($this->folder . '/tree/b', recursive: true);
        Files::write($this->folder . '/tree/a', 'x');
        symlink($this->folder . '/other', $this->folder . '/tree/b/linked');
        symlink($this->folder . '/tree/a', $this->folder . '/tree/file');

        self::assertSame(['b/linked'], Folders::links($this->folder . '/tree'));
    }

    public function testTheNamesLeftOutOfTheFolderAreNotListed(): void
    {
        mkdir($this->folder . '/tree/vendor/sub', recursive: true);
        Files::write($this->folder . '/tree/vendor/file', 'x');
        mkdir($this->folder . '/tree/src/vendor', recursive: true);
        Files::write($this->folder . '/tree/src/vendor/file', 'x');
        symlink($this->folder . '/tree/src', $this->folder . '/tree/vendor/linked');

        self::assertSame(['src/vendor/file'], Folders::files($this->folder . '/tree', ['vendor']));
        self::assertSame([], Folders::links($this->folder . '/tree', ['vendor']));
    }

    public function testAMissingFolderCannotBeListed(): void
    {
        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot list "%s/missing": ', $this->folder));
        Folders::files($this->folder . '/missing');
    }

    /**
     * Writes `tree/` with nested files and a link to `kept/`, a folder holding a file.
     */
    private function treeWithALinkToAnotherFolder(): void
    {
        mkdir($this->folder . '/kept');
        Files::write($this->folder . '/kept/file', 'x');
        mkdir($this->folder . '/tree/a/b', recursive: true);
        Files::write($this->folder . '/tree/a/b/file', 'x');
        Files::write($this->folder . '/tree/file', 'x');
        symlink($this->folder . '/kept', $this->folder . '/tree/link');
    }

    public function testEachNameOfAFolderIsReadInTurnAndAMissingFolderHasNone(): void
    {
        $folder = sys_get_temp_dir() . '/orbel-each-' . bin2hex(random_bytes(4));
        self::assertSame([], iterator_to_array(Folders::each($folder)));
        mkdir($folder);
        touch($folder . '/a');

        try {
            $paths = iterator_to_array(Folders::each($folder));
            sort($paths);
            self::assertSame([$folder . '/.', $folder . '/..', $folder . '/a'], $paths);
        } finally {
            Folders::remove($folder);
        }
    }
}
