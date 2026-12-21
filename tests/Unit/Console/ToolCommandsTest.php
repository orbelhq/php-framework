<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Cache\Cache;
use Orbel\Cache\Entry;
use Orbel\Cache\Expiring;
use Orbel\Console\Arguments;
use Orbel\Console\Bypasses;
use Orbel\Console\Command;
use Orbel\Console\Commands\CacheClearCommand;
use Orbel\Console\Commands\CachePruneCommand;
use Orbel\Console\Commands\CheckCommand;
use Orbel\Console\Commands\OpenApiCommand;
use Orbel\Console\Commands\RoutesCommand;
use Orbel\Console\Commands\ServeCommand;
use Orbel\Console\Output;
use Orbel\Console\PhpstanSettings;
use Orbel\Console\SystemRunner;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\AppLoader;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\ProjectFile;
use Orbel\Tests\Fixtures\RecordingRunner;
use Orbel\Tests\Fixtures\UndeletableEntry;
use Override;
use PHPUnit\Framework\TestCase;

final class ToolCommandsTest extends TestCase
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

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-tools-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/vendor/bin', recursive: true);
        mkdir($this->project . '/routes');
        file_put_contents($this->project . '/composer.json', '{}');
        file_put_contents(
            $this->project . '/routes/v1.php',
            ProjectFile::routes("\$router->get('/ping', static fn (): array => [])->summary('Ping');"),
        );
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
        self::assertSame([1, "✓ bypasses\n✓ style\n✓ analyse\n✗ tests\n1 test failed\n"], $this->execute($check, []));
    }

    public function testCheckFailsWhenACheckIsTurnedOff(): void
    {
        $this->tools('echo "tested\\n";', ['ignoreErrors' => ['#.#']]);
        $check = $this->check();
        [$exitCode, $steps] = $this->steps($check);

        self::assertSame(1, $exitCode);
        self::assertSame(
            ['name' => 'bypasses', 'passed' => false, 'exit_code' => 1, 'output' => self::IGNORED],
            $steps[0],
        );
        self::assertSame(
            [1, "✗ bypasses\n" . self::IGNORED . "\n✓ style\n✓ analyse\n✓ tests\n"],
            $this->execute($check, []),
        );
    }

    public function testCheckReportsAMissingToolAndRunsTheOthers(): void
    {
        $this->tool('php-cs-fixer', 'echo "styled\\n";');
        $this->phpstan([]);
        $check = $this->check();

        [$exitCode, $printed] = $this->execute($check, []);

        self::assertSame(1, $exitCode);
        self::assertStringStartsWith(
            "✓ bypasses\n✓ style\n✓ analyse\n✗ tests\nCould not open input file: vendor/bin/phpunit",
            $printed,
        );
    }

    public function testOpenApiPrintsOrWritesTheDocument(): void
    {
        $openApi = new OpenApiCommand(new AppLoader($this->project));
        $printed = $this->execute($openApi, [])[1];
        $document = Json::decode($printed);
        $file = $this->project . '/openapi.json';

        self::assertSame('3.1.0', $document['openapi'] ?? null);
        self::assertStringContainsString("\n        \"/v1/ping\": {\n", $printed);
        self::assertSame(
            [0, '{"written":"' . $file . '"}' . "\n"],
            $this->execute($openApi, ['--output=' . $file, '--json']),
        );
        self::assertSame($document, Json::decode((string) file_get_contents($file)));
    }

    public function testCacheClearEmptiesTheCacheFolder(): void
    {
        mkdir($this->project . '/storage/cache', recursive: true);
        file_put_contents($this->project . '/storage/cache/entry.cache', 'cached');

        self::assertSame([0, "Cache cleared.\n"], $this->execute(new CacheClearCommand($this->project), []));
        self::assertFileDoesNotExist($this->project . '/storage/cache/entry.cache');
    }

    public function testCachePruneDeletesOnlyTheExpiredEntries(): void
    {
        $cache = new Cache($this->project . '/storage/cache');
        $cache->set('live', 'value');
        $expired = sprintf('%s/storage/cache/%s.cache', $this->project, hash('sha256', 'old'));
        Files::write($expired, new Entry('old', new Expiring('value', time() - 1))->encode());

        $printed = $this->execute(new CachePruneCommand($this->project), []);

        self::assertSame([0, "Expired cache entries deleted.\n"], $printed);
        self::assertFileDoesNotExist($expired);
        self::assertSame('value', $cache->get('live'));
    }

    public function testCachePruneAnswersAsJson(): void
    {
        self::assertSame(
            [0, '{"pruned":true}' . "\n"],
            $this->execute(new CachePruneCommand($this->project), ['--json']),
        );
    }

    public function testCachePruneOfAProjectWithoutCacheDeletesNothing(): void
    {
        self::assertSame(
            [0, "Expired cache entries deleted.\n"],
            $this->execute(new CachePruneCommand($this->project), []),
        );
        self::assertDirectoryDoesNotExist($this->project . '/storage/cache');
    }

    public function testCachePruneFailsWhenAnEntryIsLeft(): void
    {
        $prune = new CachePruneCommand($this->project);
        [$printed, $json] = UndeletableEntry::in($this->project . '/storage/cache', fn(): array => [
            $this->execute($prune, []),
            $this->execute($prune, ['--json']),
        ]);

        self::assertSame([1, "Some expired cache entries are left for the next run.\n"], $printed);
        self::assertSame([1, '{"pruned":false}' . "\n"], $json);
    }

    public function testRoutesAreListedAsATable(): void
    {
        file_put_contents(
            $this->project . '/routes/v1.php',
            ProjectFile::routes(
                "\$router->get('/ping', static fn (): array => [])->summary('Ping');",
                "\$router->put('/users/{id}', [Orbel\\Tests\\Fixtures\\UserController::class, 'show']);",
            ),
        );

        self::assertSame(
            [
                0,
                "METHOD  PATH            VERSION  HANDLER                                   SUMMARY\n"
                . "GET     /v1/ping        1        Closure                                   Ping\n"
                . "PUT     /v1/users/{id}  1        Orbel\\Tests\\Fixtures\\UserController@show\n",
            ],
            $this->execute(new RoutesCommand(new AppLoader($this->project)), []),
        );
    }

    public function testOpenApiReportsAFileItCannotWrite(): void
    {
        mkdir($this->project . '/openapi.json');
        $file = $this->project . '/openapi.json';

        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot write "%s": ', $file));
        $this->execute(new OpenApiCommand(new AppLoader($this->project)), ['--output=' . $file]);
    }

    public function testServeStartsThePhpServerOnTheGivenAddress(): void
    {
        $runner = new RecordingRunner();

        self::assertSame(
            [0, "Orbel API on http://0.0.0.0:8080 (Ctrl+C to stop)\n"],
            $this->execute(new ServeCommand($runner), ['--host=0.0.0.0', '--port=8080']),
        );
        self::assertSame(
            [[PHP_BINARY, '-S', '0.0.0.0:8080', '-t', 'public', 'public/index.php']],
            $runner->streamed,
        );
    }

    private function check(): CheckCommand
    {
        $runner = new SystemRunner($this->project);

        return new CheckCommand($runner, new Bypasses($this->project, new PhpstanSettings($this->project, $runner)));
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

    private function tool(string $name, string $script): void
    {
        file_put_contents($this->project . '/vendor/bin/' . $name, "<?php\n" . $script . "\n");
    }

    /**
     * @param list<string> $argv
     *
     * @return array{int, string}
     */
    private function execute(Command $command, array $argv): array
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $exitCode = $command->run(Arguments::parse($argv), new Output($stream));
        rewind($stream);

        return [$exitCode, (string) stream_get_contents($stream)];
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
     * The exit code and the steps of `orbel check --json`.
     *
     * @return array{int, array<mixed>}
     */
    private function steps(CheckCommand $check): array
    {
        [$exitCode, $printed] = $this->execute($check, ['--json']);
        $report = Json::decode($printed);
        $steps = $report['steps'] ?? null;
        self::assertIsArray($steps);
        self::assertSame($exitCode === 0, $report['passed'] ?? null);

        return [$exitCode, $steps];
    }
}
