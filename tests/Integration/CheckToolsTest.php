<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Console\CheckTools;
use Orbel\Console\ModuleMap;
use Orbel\Console\PhpstanConfig;
use Orbel\Console\ProjectCode;
use Orbel\Console\SystemRunner;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * The style and the analysis of `orbel check` with the real tools, on files whose names a setting could break.
 */
final class CheckToolsTest extends TestCase
{
    /** A name with what NEON, JSON or PHPStan read in a value: a quote, a `%`, a space and a letter outside ASCII. */
    private const string ODD = 'Odd "100%\' é.php';

    /** Each file of code that the tools must read, with the name of its function, two in folders PHPStan skips. */
    private const array WRONG_FILES = [
        self::ODD => 'odd',
        'src/.hidden/Hidden.php' => 'hidden',
        'src/CVS/Kept.php' => 'kept',
    ];

    private const string WRONG = "<?php\n\ndeclare(strict_types=1);\n\nfunction %s(): int { return 'x'; }\n";

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-tools-' . bin2hex(random_bytes(4));
        Folders::create($this->project, Folders::PRIVATE_FOLDER);
        symlink(dirname(__DIR__, 2) . '/vendor', $this->project . '/vendor');
        $includes = "includes:\n    - " . dirname(__DIR__, 2) . "/extension.neon\n";
        Files::write($this->project . '/phpstan.neon.dist', $includes);

        foreach (self::WRONG_FILES as $file => $name) {
            Folders::create(dirname($this->project . '/' . $file), Folders::PRIVATE_FOLDER);
            Files::write($this->project . '/' . $file, sprintf(self::WRONG, $name));
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testTheStyleReadsEveryFileWhateverItsName(): void
    {
        $style = $this->steps()[0];

        self::assertFalse($style['passed']);
        self::assertStringContainsString(self::ODD, $style['output']);
        self::assertStringContainsString('src/.hidden/Hidden.php', $style['output']);
    }

    public function testTheAnalysisReadsEveryFileWhateverItsName(): void
    {
        $analysis = $this->steps()[1];

        self::assertFalse($analysis['passed']);
        self::assertStringContainsString('Function odd() should return int but returns string.', $analysis['output']);
        self::assertStringContainsString('Function hidden() should return int but returns', $analysis['output']);
        self::assertStringContainsString('Function kept() should return int but returns', $analysis['output']);
    }

    /**
     * @return list<array{name: string, passed: bool, exit_code: int, output: string}>
     */
    private function steps(): array
    {
        $runner = new SystemRunner($this->project);
        $code = new ProjectCode($this->project);

        return new CheckTools($runner, new PhpstanConfig($code, new ModuleMap($runner)))->run();
    }
}
