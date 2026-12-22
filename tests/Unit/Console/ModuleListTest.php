<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ModuleList;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ModuleListTest extends TestCase
{
    private const string HEAD = "parameters:\n    level: max\n    orbel:\n        # The modules.\n";

    private const string TAIL = "\n    tmpDir: var\n";

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-modules-' . bin2hex(random_bytes(4));
        mkdir($this->project);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testAModuleJoinsAnEmptyMap(): void
    {
        $this->write('        modules: []');

        self::assertSame(
            self::HEAD . "        modules:\n            App\\Products: []" . self::TAIL,
            new ModuleList($this->project)->with('Products'),
        );
    }

    public function testAModuleComesFirstWithTheIndentOfTheOthersAndTheRestStays(): void
    {
        $map = "\n          # Each domain.\n\n          App\\Orders:\n            - App\\Users\n"
            . "        # Kept.\n          App\\ProductsArchive: []";
        $this->write('        modules:' . $map);

        self::assertSame(
            self::HEAD . "        modules:\n          App\\Products: []" . $map . self::TAIL,
            new ModuleList($this->project)->with('Products'),
        );
    }

    public function testAFileWithWindowsLineEndingsKeepsThem(): void
    {
        $file = "parameters:\r\n    orbel:\r\n        modules:\r\n            App\\Users: []\r\n    level: max\r\n";
        file_put_contents($this->project . '/phpstan.neon.dist', $file);

        self::assertSame(
            str_replace("modules:\r\n", "modules:\r\n            App\\Products: []\r\n", $file),
            new ModuleList($this->project)->with('Products'),
        );
    }

    #[TestWith(["        modules:\n            App\\Products: []"])]
    #[TestWith(["        modules:\n            App\\Users: []\n\n        # Later.\n            'App\\Products' : []"])]
    #[TestWith(["        modules:\n            \"App\\\\Products\":\n                - App\\Users"])]
    public function testAModuleThatIsListedIsNotListedAgain(string $map): void
    {
        $this->write($map);

        self::assertNull(new ModuleList($this->project)->with('Products'));
    }

    #[TestWith(['        modules: {}'])]
    #[TestWith(['        modules: [App\Users: []]'])]
    #[TestWith(['        modules: [] # none yet'])]
    #[TestWith(["\tmodules: []"])]
    #[TestWith(['        modules:'])]
    #[TestWith(["        legacy: []\n        modules: []"])]
    #[TestWith(['        names: []'])]
    public function testAMapWrittenAnotherWayIsLeftToTheDeveloper(string $map): void
    {
        $this->write($map);

        $this->expectExceptionObject(new RuntimeException(
            'phpstan.neon.dist cannot list App\Products: write "modules:" first under parameters.orbel, with [] or one '
                . 'module a line, and "App\Products: []" in it.',
        ));

        new ModuleList($this->project)->with('Products');
    }

    #[TestWith(["parameters:\n    other:\n        modules: []\n"])]
    #[TestWith(["orbel:\n    modules: []\nparameters:\n    level: max\n"])]
    #[TestWith(["parameters:\n    other:\n        orbel:\n            modules: []\n"])]
    public function testAMapOutsideParametersOrbelIsNotTheMap(string $file): void
    {
        file_put_contents($this->project . '/phpstan.neon.dist', $file);

        $this->expectException(RuntimeException::class);

        new ModuleList($this->project)->with('Products');
    }

    public function testAProjectWithoutTheFileIsRefused(): void
    {
        $this->expectException(RuntimeException::class);

        new ModuleList($this->project)->with('Products');
    }

    public function testTheContentsAreWrittenToTheFile(): void
    {
        $list = new ModuleList($this->project);

        self::assertSame([], $list->write(null));
        self::assertFileDoesNotExist($this->project . '/phpstan.neon.dist');
        self::assertSame(['phpstan.neon.dist'], $list->write('parameters: []'));
        self::assertStringEqualsFile($this->project . '/phpstan.neon.dist', 'parameters: []');
    }

    private function write(string $map): void
    {
        file_put_contents($this->project . '/phpstan.neon.dist', self::HEAD . $map . self::TAIL);
    }
}
