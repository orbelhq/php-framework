<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ShellRunner;
use PHPUnit\Framework\TestCase;

final class ShellRunnerTest extends TestCase
{
    private const array REPORT = ['sh', '-c', 'pwd; echo "a problem" >&2; exit 3'];

    public function testCaptureRunsEachArgumentFromTheProjectFolderWithItsErrors(): void
    {
        $folder = (string) realpath(sys_get_temp_dir());

        self::assertSame(
            ['exit_code' => 3, 'output' => $folder . "\na problem"],
            new ShellRunner($folder)->capture(self::REPORT),
        );
    }

    public function testStreamAnswersTheExitCodeOfTheCommand(): void
    {
        $this->expectOutputString('');

        self::assertSame(4, new ShellRunner(sys_get_temp_dir())->stream(['sh', '-c', 'exit 4']));
    }
}
