<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use Orbel\Console\Fingerprint;
use Orbel\Tests\NewProject;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FingerprintTest extends TestCase
{
    /** The tests of the command `orbel` have the same files, and expect the same value. */
    private const string CODE = 'e5b702d4653cd23bcac6d5de45d7cbd57445b0505ad1c5907b69d9f67fe88925';

    private const array FILES = [
        'composer.lock' => "{\"packages\": []}\n",
        'packages/auth/composer.json' => "{\"name\": \"orbel/auth\"}\n",
        'packages/auth/src/SignIn.php' => "<?php\n\necho 3;\n",
        'packages/auth/stubs/notes.md' => "A model.\n",
        'src/a.php' => "<?php\n",
        'src/a/Zeta.php' => "<?php\n\necho 1;\n",
        'src/a-b/Alpha.php' => "<?php\r\n\r\necho 2;\r\n",
        'src/été.php' => "<?php\n// été\n",
        'src/Empty.txt' => '',
    ];

    private string $root = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = NewProject::empty();

        foreach (self::FILES as $file => $content) {
            $this->write($file, $content);
        }
    }

    public function testIsTheOneOfTheCommandOrbel(): void
    {
        self::assertSame(self::CODE, new Fingerprint($this->root)->code());
    }

    #[TestWith(['src/.hidden.txt'])]
    #[TestWith(['src/.hidden/Alpha.php'])]
    #[TestWith(['.env'])]
    #[TestWith(['composer.json'])]
    #[TestWith(['tests/AlphaTest.php'])]
    #[TestWith(['packages/auth/tests/Users/AlphaTest.php'])]
    #[TestWith(['packages/auth/README.md'])]
    #[TestWith(['packages/auth/vendor/a/Alpha.php'])]
    #[TestWith(['packages/auth/.gitattributes'])]
    public function testLeavesOut(string $file): void
    {
        $this->write($file, 'not counted');

        self::assertSame(self::CODE, new Fingerprint($this->root)->code());
    }

    #[TestWith(['src/Alpha.php'])]
    #[TestWith(['src/a/b/c/Alpha.php'])]
    #[TestWith(['composer.lock'])]
    #[TestWith(['packages/auth/composer.json'])]
    #[TestWith(['packages/auth/src/Alpha.php'])]
    #[TestWith(['packages/auth/notes.md.php'])]
    #[TestWith(['packages/auth/rcmd'])]
    #[TestWith(['packages/auth/tests'])]
    #[TestWith(['packages/tests/src/Alpha.php'])]
    #[TestWith(['src/packages/auth/tests/Alpha.php'])]
    #[TestWith(['packages/auth/src/tests/Alpha.php'])]
    #[TestWith(['packages/auth/stubs/notes.md'])]
    #[TestWith(['src/a/tests/Alpha.php'])]
    #[TestWith(['src/a/notes.md'])]
    public function testChangesWith(string $file): void
    {
        $this->write($file, 'counted');

        self::assertNotSame(self::CODE, new Fingerprint($this->root)->code());
    }

    public function testCountsTheFilesOfAFolderThatIsALink(): void
    {
        $elsewhere = NewProject::with('src/Shared/Alpha.php', '<?php');
        symlink("{$elsewhere}/src/Shared", "{$this->root}/src/Shared");
        $before = new Fingerprint($this->root)->code();

        file_put_contents("{$elsewhere}/src/Shared/Alpha.php", '<?php echo 1;');

        self::assertNotSame($before, new Fingerprint($this->root)->code());
    }

    public function testReadsAProjectWithoutCode(): void
    {
        self::assertSame(hash('sha256', ''), new Fingerprint(sys_get_temp_dir() . '/nowhere')->code());
    }

    #[TestWith(['migrations/20260102_000000_cut_orders.mysql.sql'])]
    #[TestWith(['migrations/mysql/20260102_000000_cut_orders.mysql.sql'])]
    public function testNamesEachMigrationWithoutItsFolder(string $file): void
    {
        $this->write($file, "ALTER TABLE orders ADD paid_at DATETIME(6);\r\n");
        $this->write('migrations/notes.txt', 'not counted');

        $migrations = new Fingerprint($this->root)->migrations();

        $hash = 'cd1f2c4908b873b0dac750dba3995093823e134475ac2062b01cc24eea2cf354';
        self::assertSame($hash, $migrations['20260102_000000_cut_orders.mysql.sql'] ?? null);
        self::assertArrayNotHasKey('notes.txt', $migrations);
    }

    public function testLeavesOutAMigrationThatNoDatabaseRuns(): void
    {
        $before = new Fingerprint($this->root)->migrations();
        $this->write('migrations/old/' . NewProject::LOCKS, 'DROP TABLE orders');

        self::assertSame($before, new Fingerprint($this->root)->migrations());
    }

    private function write(string $file, string $content): void
    {
        $path = "{$this->root}/{$file}";
        is_dir(dirname($path)) || mkdir(dirname($path), recursive: true);
        file_put_contents($path, $content);
    }
}
