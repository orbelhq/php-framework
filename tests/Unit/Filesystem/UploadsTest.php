<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Filesystem;

use InvalidArgumentException;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use Orbel\Filesystem\Folders;
use Orbel\Filesystem\Uploads;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class UploadsTest extends TestCase
{
    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-uploads-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    #[TestWith(['Report.PDF', '.pdf'])]
    #[TestWith(['notes.tar.gz', '.gz'])]
    #[TestWith(['page.html', ''])]
    #[TestWith(['shell.php', ''])]
    #[TestWith(["a.pdf\n", ''])]
    #[TestWith(['README', ''])]
    public function testOnlyAnExtensionThatNoOneRunsIsKept(string $name, string $extension): void
    {
        $path = new Uploads($this->folder)->store(self::file($name), 'user_files');

        self::assertMatchesRegularExpression(
            '#^uploads/user_files/[0-9a-f]{32}' . preg_quote($extension, '#') . '$#',
            $path,
        );
        self::assertStringEqualsFile($this->folder . '/' . substr($path, strlen('uploads/')), 'text');
    }

    public function testAStoredFileIsFoundByItsPathAndDeletedOnce(): void
    {
        $uploads = new Uploads($this->folder);
        $path = $uploads->store(self::file('notes'), 'notes');

        self::assertStringEqualsFile((string) $uploads->locate($path), 'text');
        self::assertSame([true, false], [$uploads->delete($path), $uploads->delete($path)]);
        self::assertFileDoesNotExist((string) $uploads->locate($path));
    }

    #[TestWith([''])]
    #[TestWith(['notes/%s.txt'])]
    #[TestWith(['uploads/%s.txt'])]
    #[TestWith(['uploads/../%s.txt'])]
    #[TestWith(['uploads/notes/../%s.txt'])]
    #[TestWith(['uploads/notes/..'])]
    #[TestWith(['uploads/notes/.env'])]
    #[TestWith(['/uploads/notes/%s.txt'])]
    #[TestWith(["uploads/notes/%s.txt\n"])]
    #[TestWith(["uploads/notes/%s.txt\0"])]
    #[TestWith(['uploads/notes/%s.tar.gz'])]
    #[TestWith(['uploads/notes/%s/a.txt'])]
    public function testAnyOtherPathIsThatOfNoFile(string $pattern): void
    {
        $uploads = new Uploads($this->folder);
        $path = sprintf($pattern, str_repeat('a', 32));

        self::assertSame([null, false], [$uploads->locate($path), $uploads->delete($path)]);
    }

    #[TestWith(['../files'])]
    #[TestWith(['a/b'])]
    #[TestWith([''])]
    public function testTheFolderIsAPlainName(string $folder): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            sprintf('"%s" is no name of a folder: write it user_photos.', $folder),
        ));

        new Uploads($this->folder)->store(self::file('a.pdf'), $folder);
    }

    private static function file(string $name): UploadedFile
    {
        return new UploadedFile(Stream::create('text'), 4, UPLOAD_ERR_OK, $name);
    }
}
