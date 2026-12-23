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
            '#^user_files/[0-9a-f]{32}' . preg_quote($extension, '#') . '$#',
            $path,
        );
        self::assertStringEqualsFile($this->folder . '/' . $path, 'text');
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
