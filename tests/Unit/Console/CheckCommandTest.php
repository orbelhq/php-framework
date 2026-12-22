<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Bypasses;
use Orbel\Console\Commands\CheckCommand;
use Orbel\Console\PhpstanSettings;
use Orbel\Console\ProjectCode;
use Orbel\Console\SystemRunner;
use Orbel\Console\TestRun;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\CommandRun;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * `orbel check` with tools that print what they are given and exit as told.
 */
final class CheckCommandTest extends TestCase
{
    private const string IGNORED = 'PHPStan settings: errors are ignored (ignoreErrors or a baseline)';

    /** The settings that `orbel check` requires of PHPStan. */
    private const array REQUIRED = [
        'level' => 'max',
        'ignoreErrors' => [],
        'excludePaths' => ['analyseAndScan' => [], 'analyse' => []],
        'strictRulesInstalled' => true,
        'orbel' => [],
    ];

    /** The start of the code of a PHPUnit that writes its log: the content and `);` follow. */
    private const string LOGS = 'file_put_contents($argv[array_search("--log-events-text", $argv, true) + 1],';

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-check-test-' . bin2hex(random_bytes(4));
        Folders::create($this->project . '/vendor/bin', Folders::PRIVATE_FOLDER);
        file_put_contents($this->project . '/composer.json', '{}');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testCheckRunsEachToolAndFailsWhenOneFails(): void
    {
        $this->tools('echo "1 test failed\\n"; exit(1);', []);
        $check = $this->check();
        [$exitCode, $steps] = $this->steps($check);

        self::assertSame(1, $exitCode);
        self::assertSame(['name' => 'bypasses', 'passed' => true, 'exit_code' => 0, 'output' => ''], $steps[0]);
        self::assertSame(
            ['passed' => false, 'exit_code' => 1, 'output' => '1 test failed'],
            array_diff_key((array) $steps[3], ['name' => 0]),
        );
        self::assertSame([1, "✓ bypasses\n✓ style\n✓ analyse\n✗ tests\n1 test failed\n"], CommandRun::of($check, []));
    }

    public function testCheckFailsWhenACheckIsTurnedOff(): void
    {
        $this->tools(self::finishing('echo "tested\\n";'), ['ignoreErrors' => ['#.#']]);
        $check = $this->check();
        [$exitCode, $steps] = $this->steps($check);

        self::assertSame(1, $exitCode);
        self::assertSame(
            ['name' => 'bypasses', 'passed' => false, 'exit_code' => 1, 'output' => self::IGNORED],
            $steps[0],
        );
        self::assertSame(
            [1, "✗ bypasses\n" . self::IGNORED . "\n✓ style\n✓ analyse\n✓ tests\n"],
            CommandRun::of($check, []),
        );
    }

    public function testCheckRunsEveryTestWithoutTheSettingsOfTheProjectAndRemovesItsLog(): void
    {
        $this->tools(self::finishing('echo implode(" ", array_slice($argv, 1)), " ", ini_get("memory_limit");'), []);
        [$exitCode, $steps] = $this->steps($this->check());
        $options = '--no-configuration --no-progress --do-not-cache-result --fail-on-all-issues --log-events-text ';
        $output = is_array($steps[3]) ? $steps[3]['output'] ?? null : null;
        self::assertIsString($output);

        self::assertSame(0, $exitCode);
        self::assertMatchesRegularExpression('#^' . $options . '/\S+/phpunit\.log tests 1G$#', $output);
        self::assertDirectoryDoesNotExist(dirname(substr($output, strlen($options), -strlen(' tests 1G'))));
    }

    public function testTestsThatEndPhpBeforePhpunitFinishedFail(): void
    {
        $this->tools(self::LOGS . ' "Test Passed\\n");', []);

        self::assertSame(
            [1, "✓ bypasses\n✓ style\n✓ analyse\n✗ tests\n" . TestRun::CUT_SHORT . "\n"],
            CommandRun::of($this->check(), []),
        );
    }

    public function testALogThatDoesNotEndWithTheLineOfPhpunitFails(): void
    {
        $this->tools(sprintf('%s "Test Passed\\nx%s\\n");', self::LOGS, TestRun::FINISHED), []);

        self::assertSame(
            [1, "✓ bypasses\n✓ style\n✓ analyse\n✗ tests\n" . TestRun::CUT_SHORT . "\n"],
            CommandRun::of($this->check(), []),
        );
    }

    public function testTestsThatLeaveNoLogFail(): void
    {
        $this->tools('echo "tested\\n";', []);

        self::assertSame(
            [1, "✓ bypasses\n✓ style\n✓ analyse\n✗ tests\ntested\n" . TestRun::CUT_SHORT . "\n"],
            CommandRun::of($this->check(), []),
        );
    }

    public function testCheckReportsAMissingToolAndRunsTheOthers(): void
    {
        $this->tool('php-cs-fixer', 'echo "styled\\n";');
        $this->phpstan([]);
        $check = $this->check();

        [$exitCode, $printed] = CommandRun::of($check, []);

        self::assertSame(1, $exitCode);
        self::assertStringStartsWith(
            "✓ bypasses\n✓ style\n✓ analyse\n✗ tests\nCould not open input file: vendor/bin/phpunit",
            $printed,
        );
    }

    private function check(): CheckCommand
    {
        $runner = new SystemRunner($this->project);

        $bypasses = new Bypasses(new ProjectCode($this->project), new PhpstanSettings($this->project, $runner));

        return new CheckCommand($runner, $bypasses);
    }

    /**
     * A PHPStan that prints these settings, over the required ones, to `dump-parameters`, and analyses with success.
     *
     * @param array<string, mixed> $settings
     */
    private function phpstan(array $settings): void
    {
        $dump = var_export(json_encode($settings + self::REQUIRED, JSON_THROW_ON_ERROR), true);
        $this->tool('phpstan', sprintf('echo ($argv[1] ?? "") === "dump-parameters" ? %s : "analysed\\n";', $dump));
    }

    /**
     * A styling tool that passes, PHPStan with these parameters, and PHPUnit running this code.
     *
     * @param array<string, mixed> $phpstan
     */
    private function tools(string $phpunit, array $phpstan): void
    {
        $this->tool('php-cs-fixer', 'echo "styled\\n";');
        $this->phpstan($phpstan);
        $this->tool('phpunit', $phpunit);
    }

    /**
     * The code of a PHPUnit that logs the end of a run that passed.
     */
    private static function finishing(string $code): string
    {
        return sprintf('%s "Test Passed\\n%s\\n"); %s', self::LOGS, TestRun::FINISHED, $code);
    }

    /**
     * The exit code and the steps of `orbel check --json`.
     *
     * @return array{int, array<mixed>}
     */
    private function steps(CheckCommand $check): array
    {
        [$exitCode, $printed] = CommandRun::of($check, ['--json']);
        $report = Json::decode($printed);
        $steps = $report['steps'] ?? null;
        self::assertIsArray($steps);
        self::assertSame($exitCode === 0, $report['passed'] ?? null);

        return [$exitCode, $steps];
    }

    private function tool(string $name, string $script): void
    {
        file_put_contents($this->project . '/vendor/bin/' . $name, "<?php\n" . $script . "\n");
    }
}
