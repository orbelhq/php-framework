<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Commands\MakeResourceCommand;
use Orbel\Console\Commands\RoutesCommand;
use Orbel\Console\Kernel;
use Orbel\Console\Output;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Foundation\AppLoader;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\EchoCommand;
use Orbel\Tests\Fixtures\HelloCommand;
use Orbel\Tests\Fixtures\ProjectFile;
use Orbel\Tests\Fixtures\WarningCommand;
use Override;
use PHPUnit\Framework\TestCase;

final class KernelTest extends TestCase
{
    private const array PING = [
        'routes' => [
            [
                'method' => 'GET',
                'path' => '/v1/ping',
                'version' => 1,
                'handler' => 'Closure',
                'summary' => 'Ping',
                'rules' => [],
                'mcp' => false,
            ],
        ],
    ];

    private const array COMMANDS = [
        'serve', 'up', 'down', 'logs', 'about', 'check', 'routes', 'version:new', 'version:deprecate',
        'migrate', 'migrate:status', 'db:seed', 'cache:clear', 'cache:prune', 'openapi', 'make:resource',
        'make:api', 'make:controller', 'make:middleware', 'make:command', 'make:test', 'make:migration',
        'ai:install', 'mcp',
    ];

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-project-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testRoutesAreListedAsJson(): void
    {
        $project = $this->directory;
        $this->writePing();

        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => new Kernel([new RoutesCommand(new AppLoader($project))], $output),
            ['orbel', 'routes', '--json'],
        );

        self::assertSame([0, self::PING], [$exitCode, Json::decode($printed)]);
    }

    public function testCommandsDeclaredByInstalledPackagesAreAvailable(): void
    {
        $project = $this->directory;
        mkdir($project . '/vendor/composer', recursive: true);
        $installed = [
            'packages' => [['name' => 'acme/hello', 'extra' => ['orbel' => ['commands' => [HelloCommand::class]]]]],
        ];
        file_put_contents($project . '/vendor/composer/installed.json', json_encode($installed));

        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => Kernel::default($project, $output),
            ['orbel', 'hello'],
        );

        self::assertSame(0, $exitCode);
        self::assertSame('Hello from ' . $project . PHP_EOL, $printed);
    }

    public function testCommandsDeclaredAsJsonObjectsAreAvailable(): void
    {
        $project = $this->directory;
        $this->writeObjectDeclarations();

        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => Kernel::default($project, $output),
            ['orbel', 'hello'],
        );

        self::assertSame([0, 'Hello from ' . $project . PHP_EOL], [$exitCode, $printed]);
    }

    public function testUnknownCommandsFail(): void
    {
        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => new Kernel([], $output),
            ['orbel', 'deploy'],
        );

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('Unknown command "deploy".', $printed);
    }

    public function testTheListGivesEveryCommandWithItsDescription(): void
    {
        [$exitCode, $list] = $this->defaultList();
        $commands = $list['commands'] ?? null;
        self::assertIsArray($commands);
        $descriptions = array_column($commands, 'description');

        self::assertSame(
            [0, null, self::COMMANDS],
            [$exitCode, $list['error'] ?? null, array_column($commands, 'name')],
        );
        self::assertCount(count($commands), $descriptions);
        self::assertContainsOnlyString($descriptions);
        self::assertNotContains('', $descriptions);
    }

    public function testAnUnknownCommandIsAnErrorInTheJsonList(): void
    {
        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => new Kernel([], $output),
            ['orbel', 'deploy', '--json'],
        );

        self::assertSame(1, $exitCode);
        self::assertSame(
            ['version' => Application::VERSION, 'commands' => [], 'error' => 'Unknown command deploy'],
            Json::decode($printed),
        );
    }

    public function testACommandThatThrowsPrintsTheErrorAndFails(): void
    {
        $kernel = static fn(Output $output): Kernel => new Kernel([new MakeResourceCommand('/project')], $output);
        $message = 'Give a name in PascalCase, of at most 40 characters: orbel make:resource Product name:string';

        self::assertSame([1, 'Error: ' . $message . PHP_EOL], $this->runKernel($kernel, ['orbel', 'make:resource']));
        self::assertSame(
            [1, Json::encode(['error' => $message]) . PHP_EOL],
            $this->runKernel($kernel, ['orbel', 'make:resource', '--json']),
        );
    }

    public function testAWarningOfACommandIsItsError(): void
    {
        $kernel = static fn(Output $output): Kernel => new Kernel([new WarningCommand()], $output);
        $level = error_reporting(E_ALL);

        try {
            $result = $this->runKernel($kernel, ['orbel', 'warn']);
        } finally {
            error_reporting($level);
        }

        $place = dirname(__DIR__, 2) . '/Fixtures/WarningCommand.php:32';
        self::assertSame([1, 'Error: Undefined array key "name" in ' . $place . PHP_EOL], $result);
    }

    /**
     * The exit code and the JSON list of the default kernel of a folder with no project.
     *
     * @return array{int, array<mixed>}
     */
    private function defaultList(): array
    {
        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => Kernel::default(sys_get_temp_dir() . '/orbel-none', $output),
            ['orbel', '--json'],
        );

        return [$exitCode, Json::decode($printed)];
    }

    /**
     * An installed.json whose packages, and a composer.json whose commands, are JSON objects keyed by name.
     */
    private function writeObjectDeclarations(): void
    {
        $commands = static fn(string $class): array => ['extra' => ['orbel' => ['commands' => ['hello' => $class]]]];
        mkdir($this->directory . '/vendor/composer', recursive: true);
        file_put_contents(
            $this->directory . '/vendor/composer/installed.json',
            json_encode(['packages' => ['acme/hello' => $commands(HelloCommand::class)]]),
        );
        file_put_contents($this->directory . '/composer.json', json_encode($commands(EchoCommand::class)));
    }

    private function writePing(): void
    {
        mkdir($this->directory . '/routes', recursive: true);
        file_put_contents(
            $this->directory . '/routes/v1.php',
            ProjectFile::routes("\$router->get('/ping', static fn (): array => [])->summary('Ping');"),
        );
    }

    /**
     * @param callable(Output): Kernel $kernel
     * @param list<string> $argv
     *
     * @return array{int, string}
     */
    private function runKernel(callable $kernel, array $argv): array
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $exitCode = $kernel(new Output($stream))->run($argv);
        rewind($stream);

        return [$exitCode, (string) stream_get_contents($stream)];
    }
}
