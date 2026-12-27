<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ProjectCode;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

final class ProjectCodeTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-code-' . bin2hex(random_bytes(4));
        Folders::create($this->project, Folders::PRIVATE_FOLDER);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testTheCodeIsThePhpFilesAndTheCommandsOfComposer(): void
    {
        $this->write('composer.json', '{"bin": [3, "orbel", "./bin/tool.php", "missing"]}');
        array_map($this->write(...), ['orbel', 'bin/tool.php', 'src/User.php', 'vendor/Lib.php', 'README.md']);
        $this->write('notes.txt', '<?php echo 1;');

        self::assertSame(['bin/tool.php', 'src/User.php', 'orbel'], new ProjectCode($this->project)->files());
    }

    public function testACommandOfComposerCanBeASingleFile(): void
    {
        $this->write('composer.json', '{"bin": "tool"}');
        $this->write('tool');

        self::assertSame(['tool'], new ProjectCode($this->project)->files());
    }

    public function testThePathsAreTheFilesFromTheRootOfTheSystem(): void
    {
        $this->write('composer.json', '{"bin": "tool"}');
        $this->write('tool');

        self::assertSame([$this->project . '/tool'], new ProjectCode($this->project)->paths());
    }

    public function testTheLinksToAFolderAreListed(): void
    {
        $this->write('storage/legacy/Leak.php');
        $this->write('src/User.php');
        symlink($this->project . '/storage/legacy', $this->project . '/src/Legacy');
        symlink($this->project . '/src', $this->project . '/vendor');

        self::assertSame(['src/Legacy'], new ProjectCode($this->project)->folderLinks());
    }

    public function testTheCodeOutOfTheFoldersOfAProjectIsAStray(): void
    {
        $this->write('composer.json', '{"bin": ["orbel", "bin/tool.php"]}');
        array_map($this->write(...), ['config/api.php', 'src/User.php', 'orbel', 'bin/tool.php']);
        self::assertSame([], new ProjectCode($this->project)->strays());

        array_map($this->write(...), [
            ...['.php-cs-fixer.dist.php', 'worker.php', 'bootstrap/app.php', 'bootstrap/Middleware/Audit.php'],
            ...['bootstrap/routes/users.php', 'database/seeds/users.php', 'examples/flat/src/User.php'],
            ...['public/index.php', 'tests/UserTest.php'],
        ]);
        self::assertEqualsCanonicalizing(
            ['config/api.php', 'worker.php', 'bootstrap/routes/users.php'],
            new ProjectCode($this->project)->strays(),
        );
    }

    public function testTheFormerNameOfALayerIsFoundOnceInEachDomain(): void
    {
        array_map($this->write(...), [
            ...['src/Orders/Http/OrderRoutes.php', 'src/Orders/Http/OrderController.php', 'src/Http/Client.php'],
            ...['src/Users/Interfaces/UserRoutes.php', 'src/Orders/Infrastructure/Http/Client.php'],
            'examples/layered/src/Sales/Http/SaleRoutes.php',
        ]);
        $this->write('composer.json', '{}');
        self::assertSame([], new ProjectCode($this->project)->formerLayers());

        $this->write('bootstrap/app.php');
        self::assertEqualsCanonicalizing(
            ['src/Orders/Http', 'examples/layered/src/Sales/Http'],
            new ProjectCode($this->project)->formerLayers(),
        );
    }

    private function write(string $file, string $contents = "<?php\n"): void
    {
        Folders::create(dirname($this->project . '/' . $file), Folders::PRIVATE_FOLDER);
        Files::write($this->project . '/' . $file, $contents);
    }
}
