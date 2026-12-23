<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Filesystem;

use Orbel\Filesystem\Folders;
use Orbel\Filesystem\PhpFile;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PhpFileTest extends TestCase
{
    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-php-file-' . bin2hex(random_bytes(4));
        mkdir($this->folder);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    public function testTheFunctionOfTheFileIsReturned(): void
    {
        file_put_contents($this->folder . '/double.php', '<?php return static fn(int $n): int => $n * 2;');

        self::assertSame(6, PhpFile::closure($this->folder . '/double.php', 'unused')(3));
    }

    public function testAFileThatReturnsNoFunctionNamesTheShapeToWrite(): void
    {
        $file = $this->folder . '/routes.php';
        file_put_contents($file, "<?php return ['not', 'a function'];");

        $this->expectExceptionObject(
            new RuntimeException($file . ' must return a function: return static function (Router $router): void {};'),
        );

        PhpFile::closure($file, 'return static function (Router $router): void {};');
    }

    public function testAMissingFileIsNamed(): void
    {
        $file = $this->folder . '/none.php';
        $this->expectExceptionObject(new RuntimeException("There is no {$file}: run the command in a project."));

        PhpFile::closure($file, 'unused');
    }
}
