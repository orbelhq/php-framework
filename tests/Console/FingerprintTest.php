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
    private const string CODE = 'f4ed3c43afc1cabdb6c8228ae2944abef9811dae5d9a3bbd13b342adb427fd0d';

    private const array FILES = [
        'composer.lock' => "{\"packages\": []}\n",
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
    public function testLeavesOut(string $file): void
    {
        $this->write($file, 'not counted');

        self::assertSame(self::CODE, new Fingerprint($this->root)->code());
    }

    #[TestWith(['src/Alpha.php'])]
    #[TestWith(['src/a/b/c/Alpha.php'])]
    #[TestWith(['composer.lock'])]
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
