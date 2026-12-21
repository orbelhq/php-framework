<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\SystemRunner;
use Orbel\Filesystem\FilesystemException;
use PHPUnit\Framework\TestCase;

final class SystemRunnerTest extends TestCase
{
    private const array REPORT = ['sh', '-c', 'pwd; echo "a problem" >&2; exit 3'];

    public function testCaptureRunsEachArgumentFromTheProjectFolderWithItsErrors(): void
    {
        $folder = (string) realpath(sys_get_temp_dir());

        self::assertSame(
            ['exit_code' => 3, 'output' => $folder . "\na problem"],
            new SystemRunner($folder)->capture(self::REPORT),
        );
    }

    public function testStreamPrintsTheOutputAndAnswersTheExitCode(): void
    {
        $this->expectOutputString("out\n");

        $command = ['sh', '-c', 'echo out; exit 4'];

        self::assertSame(4, new SystemRunner(sys_get_temp_dir())->stream($command));
    }

    public function testAnArgumentReachesTheProgramAsItIs(): void
    {
        $argument = '$(id) `x` "q" \'s\' ;&| *';

        self::assertSame(
            ['exit_code' => 0, 'output' => $argument],
            new SystemRunner(sys_get_temp_dir())->capture(['printf', '%s', $argument]),
        );
    }

    public function testALongOutputIsCapturedWhole(): void
    {
        $command = ['sh', '-c', 'head -c 200000 /dev/zero | tr "\\0" a'];

        self::assertSame(200000, strlen(new SystemRunner(sys_get_temp_dir())->capture($command)['output']));
    }

    public function testAProgramThatCannotStartIsReportedWhenStreamed(): void
    {
        $this->expectException(FilesystemException::class);

        new SystemRunner(sys_get_temp_dir())->stream(['/no/such/program']);
    }

    public function testAMissingProgramIsReported(): void
    {
        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage('Cannot run "/no/such/program": ');

        new SystemRunner(sys_get_temp_dir())->capture(['/no/such/program']);
    }
}
