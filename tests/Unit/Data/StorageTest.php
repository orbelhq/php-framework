<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use Orbel\Data\JsonTable;
use Orbel\Data\ModelException;
use Orbel\Data\SqlTable;
use Orbel\Data\Storage;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StorageTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-storage-' . bin2hex(random_bytes(4));
        mkdir($this->project);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testTablesAreJsonFilesByDefault(): void
    {
        self::assertInstanceOf(JsonTable::class, $this->storage()->table('products'));
    }

    public function testTablesAreSqlWithTheDatabaseStorage(): void
    {
        file_put_contents($this->project . '/.env', "STORAGE_DRIVER=database\nDB_DATABASE=:memory:\n");

        self::assertInstanceOf(SqlTable::class, $this->storage()->table('products'));
    }

    public function testATableNameOutsideTheStorageFolderIsRefused(): void
    {
        $this->expectException(ModelException::class);

        $this->storage()->table('../users');
    }

    public function testAnUploadFolderOutsideTheUploadsIsRefused(): void
    {
        $file = new UploadedFile(Stream::create('photo'), 5, UPLOAD_ERR_OK, 'photo.png');

        $this->expectExceptionObject(new ModelException('"../avatars" is not a valid folder name.'));
        $this->storage()->upload($file, '../avatars');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function uploads(): array
    {
        $png = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=',
            true,
        );

        return [
            'a document keeps its extension' => ['report.PDF', 'text', '.pdf'],
            'a page loses it' => ['page.phtm', '<html></html>', ''],
            'a script loses it' => ['run.php85', '<?php echo 1;', ''],
            'an image takes the extension of its content' => ['photo.php', $png, '.png'],
            'a name without extension stays without' => ['README', 'text', ''],
        ];
    }

    #[DataProvider('uploads')]
    public function testAnUploadKeepsOnlyAnExtensionOfTheList(string $name, string $content, string $extension): void
    {
        $file = new UploadedFile(Stream::create($content), strlen($content), UPLOAD_ERR_OK, $name);
        $umask = umask(0o022);

        try {
            $path = $this->storage()->upload($file, 'files');
        } finally {
            umask($umask);
        }

        $pattern = '#^uploads/files/[0-9a-f]{16}' . preg_quote($extension, '#') . '\z#';
        self::assertMatchesRegularExpression($pattern, $path);
        self::assertSame(0o700, fileperms($this->project . '/storage/uploads/files') & 0o777);
    }

    private function storage(): Storage
    {
        return Application::create($this->project)->container->make(Storage::class);
    }
}
