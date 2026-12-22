<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Bypasses;
use Orbel\Console\CheckTools;
use Orbel\Console\Commands\CheckCommand;
use Orbel\Console\ModuleMap;
use Orbel\Console\PhpstanConfig;
use Orbel\Console\ProjectCode;
use Orbel\Console\ProjectSettings;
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
    private const string IGNORED = 'src/Ignored.php:2 @phpstan-ignore';

    /** The map of modules of the project. */
    private const array MAP = ['orbel' => ['modules' => ['App\\Users' => []]]];

    /** The start of the code of a PHPUnit that writes its log: the content and `);` follow. */
    private const string LOGS = 'file_put_contents($argv[array_search("--log-events-text", $argv, true) + 1],';

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-check-test-' . bin2hex(random_bytes(4));
        Folders::create($this->project . '/vendor/bin', Folders::PRIVATE_FOLDER);
        Folders::create($this->project . '/src', Folders::PRIVATE_FOLDER);
        file_put_contents($this->project . '/composer.json', '{"autoload": {"psr-4": {"App\\\\": "src/"}}}');
        file_put_contents($this->project . '/vendor/autoload.php', "<?php\n");
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testCheckRunsEachToolAndFailsWhenOneFails(): void
    {
        $this->tools('echo "1 test failed\\n"; exit(1);');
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
        $this->tools(self::finishing('echo "tested\\n";'));
        file_put_contents($this->project . '/src/Ignored.php', "<?php\n// @phpstan-ignore-line\n");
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
        $this->tools(self::finishing('echo implode(" ", array_slice($argv, 1)), " ", ini_get("memory_limit");'));
        [$exitCode, $steps] = $this->steps($this->check());
        $options = '--no-configuration --no-progress --do-not-cache-result --fail-on-all-issues --log-events-text ';
        $output = is_array($steps[3]) ? $steps[3]['output'] ?? null : null;
        self::assertIsString($output);

        self::assertSame(0, $exitCode);
        self::assertMatchesRegularExpression('#^' . $options . '/\S+/phpunit\.log tests 1G$#', $output);
        self::assertDirectoryDoesNotExist(dirname(substr($output, strlen($options), -strlen(' tests 1G'))));
    }

    public function testStyleRunsWithTheSettingsOfTheCore(): void
    {
        $this->tools(self::finishing(''));
        $this->tool('php-cs-fixer', 'echo implode(" ", array_slice($argv, 1));');
        [, $steps] = $this->steps($this->check());
        $options = ' --using-cache=no --diff --show-progress=none';

        $config = ' --config=' . dirname(__DIR__, 3) . '/php-cs-fixer.php';
        self::assertSame('check' . $config . $options, self::outputOf($steps[1]));
    }

    public function testAnalysisRunsWithTheSettingsOfTheCoreOnEveryFileOfTheProject(): void
    {
        $this->code(['100%é.php', 'src/A.php']);
        $this->tools(self::finishing(''));
        $this->phpstan('echo file_get_contents(substr($argv[2], strlen("--configuration="))), "\\n", $argv[2];');
        [, $steps] = $this->steps($this->check());
        [$settings, $file] = explode("\n--configuration=", self::outputOf($steps[2]));

        self::assertSame(self::settings($this->project, dirname($file)), Json::decode($settings));
        self::assertStringContainsString('"' . $this->project . '/100%%é.php"', $settings);
        self::assertFileDoesNotExist($file);
    }

    public function testAnExtensionThatPhpstanWouldLoadStopsTheAnalysis(): void
    {
        $this->tools(self::finishing(''));
        $config = 'namespace PHPStan\\ExtensionInstaller; final class GeneratedConfig { public const EXTENSIONS = '
            . '["acme/quiet" => []]; }';
        file_put_contents($this->project . '/vendor/autoload.php', "<?php\n" . $config . "\n");
        [$exitCode, $steps] = $this->steps($this->check());

        $refused = 'PHPStan loads extensions, which the analysis of orbel check does not take: acme/quiet';
        self::assertSame(1, $exitCode);
        self::assertSame(['name' => 'analyse', 'passed' => false, 'exit_code' => 1, 'output' => $refused], $steps[2]);
    }

    public function testTestsThatEndPhpBeforePhpunitFinishedFail(): void
    {
        $this->tools(self::LOGS . ' "Test Passed\\n");');

        self::assertSame(
            [1, "✓ bypasses\n✓ style\n✓ analyse\n✗ tests\n" . TestRun::CUT_SHORT . "\n"],
            CommandRun::of($this->check(), []),
        );
    }

    public function testALogThatDoesNotEndWithTheLineOfPhpunitFails(): void
    {
        $this->tools(sprintf('%s "Test Passed\\nx%s\\n");', self::LOGS, TestRun::FINISHED));

        self::assertSame(
            [1, "✓ bypasses\n✓ style\n✓ analyse\n✗ tests\n" . TestRun::CUT_SHORT . "\n"],
            CommandRun::of($this->check(), []),
        );
    }

    public function testTestsThatLeaveNoLogFail(): void
    {
        $this->tools('echo "tested\\n";');

        self::assertSame(
            [1, "✓ bypasses\n✓ style\n✓ analyse\n✗ tests\ntested\n" . TestRun::CUT_SHORT . "\n"],
            CommandRun::of($this->check(), []),
        );
    }

    public function testCheckReportsAMissingToolAndRunsTheOthers(): void
    {
        $this->tool('php-cs-fixer', 'echo "styled\\n";');
        $this->phpstan('echo "analysed\\n";');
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
        $code = new ProjectCode($this->project);
        $modules = new ModuleMap($runner);
        $tools = new CheckTools($runner, new PhpstanConfig($code, $modules));

        return new CheckCommand(new Bypasses($code, new ProjectSettings($code, $modules)), $tools);
    }

    /**
     * A PHPStan that prints these parameters to `dump-parameters`, and runs this code to analyse.
     *
     * @param array<string, mixed> $parameters
     */
    private function phpstan(string $analyse, array $parameters = self::MAP): void
    {
        $dump = var_export(json_encode($parameters, JSON_THROW_ON_ERROR), true);
        $dumps = 'if (($argv[1] ?? "") === "dump-parameters") { echo %s; exit; } %s';
        $this->tool('phpstan', sprintf($dumps, $dump, $analyse));
    }

    /**
     * A styling tool and PHPStan that pass, and PHPUnit running this code.
     */
    private function tools(string $phpunit): void
    {
        $this->tool('php-cs-fixer', 'echo "styled\\n";');
        $this->phpstan('echo "analysed\\n";');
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

    /**
     * The settings that PHPStan gets for the project, with its files, the private folder of the run and the map of
     * `MAP`.
     *
     * @return array<string, mixed>
     */
    private static function settings(string $project, string $folder): array
    {
        $includes = [
            $project . '/vendor/phpstan/phpstan-strict-rules/rules.neon',
            dirname(__DIR__, 3) . '/extension.neon',
        ];
        $parameters = [
            'level' => 'max',
            'checkMissingOverrideMethodAttribute' => true,
            'paths' => [$project . '/100%%é.php', $project . '/src/A.php'],
            'tmpDir' => $folder . '/phpstan',
            'orbel' => ['modules' => ['App\\Users' => []]],
        ];

        return ['includes' => $includes, 'parameters' => $parameters];
    }

    /**
     * @param list<string> $files
     */
    private function code(array $files): void
    {
        foreach ($files as $file) {
            Folders::create(dirname($this->project . '/' . $file), Folders::PRIVATE_FOLDER);
            file_put_contents($this->project . '/' . $file, "<?php\n");
        }

    }

    private static function outputOf(mixed $step): string
    {
        $output = is_array($step) ? $step['output'] ?? null : null;
        self::assertIsString($output);

        return $output;
    }

    private function tool(string $name, string $script): void
    {
        file_put_contents($this->project . '/vendor/bin/' . $name, "<?php\n" . $script . "\n");
    }
}
