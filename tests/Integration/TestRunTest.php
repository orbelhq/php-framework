<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Console\SystemRunner;
use Orbel\Console\TestRun;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * The tests step of `orbel check` with the PHPUnit that Composer installed, on a project of one test.
 */
final class TestRunTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-test-run-' . bin2hex(random_bytes(4));
        Folders::create($this->project . '/tests', Folders::PRIVATE_FOLDER);
        Folders::create($this->project . '/log', Folders::PRIVATE_FOLDER);
        symlink(dirname(__DIR__, 2) . '/vendor', $this->project . '/vendor');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testATestThatPassesPasses(): void
    {
        $this->test('self::assertTrue(true);');

        self::assertSame(0, $this->tested()['exit_code']);
    }

    public function testATestThatEndsPhpWithZeroFails(): void
    {
        $this->test('exit(0);');
        $result = $this->tested();

        self::assertSame(1, $result['exit_code']);
        self::assertStringEndsWith(TestRun::CUT_SHORT, $result['output']);
    }

    public function testADeprecationFails(): void
    {
        $this->test('trigger_error("Old.", E_USER_DEPRECATED); self::assertTrue(true);');

        self::assertSame(1, $this->tested()['exit_code']);
    }

    private function test(string $body): void
    {
        $code = "<?php\n\nfinal class OneTest extends PHPUnit\\Framework\\TestCase\n{\n"
            . '    public function testOne(): void { ' . $body . " }\n}\n";
        file_put_contents($this->project . '/tests/OneTest.php', $code);
    }

    /**
     * @return array{exit_code: int, output: string}
     */
    private function tested(): array
    {
        return new TestRun(new SystemRunner($this->project))->run($this->project . '/log');
    }
}
