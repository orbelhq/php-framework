<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Codec\Json;
use Orbel\Console\CommandList;
use Orbel\Console\Commands\MakeResourceCommand;
use Orbel\Console\Kernel;
use Orbel\Console\Output;
use Orbel\Console\PackageCommands;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\EchoCommand;
use Orbel\Tests\Fixtures\HelloCommand;
use Orbel\Tests\Fixtures\WarningCommand;
use Override;
use PHPUnit\Framework\TestCase;

final class KernelTest extends TestCase
{
    private const array COMMANDS = [
        'serve', 'up', 'down', 'logs', 'about', 'check', 'routes', 'openapi', 'make resource', 'make api',
        'make migration', 'make seed', 'version new', 'version deprecate', 'migrate', 'migrate status', 'db reset',
        'db seed', 'cache clear', 'cache prune', 'ai install', 'mcp',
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

    public function testCommandsDeclaredByInstalledPackagesAreAvailable(): void
    {
        $project = $this->directory;
        mkdir($project . '/vendor/composer', recursive: true);
        $installed = [
            'packages' => [['name' => 'acme/hello', 'extra' => ['orbel' => ['commands' => [HelloCommand::class]]]]],
        ];
        file_put_contents($project . '/vendor/composer/installed.json', json_encode($installed));

        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => new Kernel(PackageCommands::of($project), $output),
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
            static fn(Output $output): Kernel => new Kernel(PackageCommands::of($project), $output),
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

        self::assertSame([2, 'Error: Unknown command "deploy": run orbel list.' . PHP_EOL], [$exitCode, $printed]);
    }

    public function testTheListGivesEveryCommandWithItsDescription(): void
    {
        [$exitCode, $list] = $this->defaultList();
        $commands = $list['commands'] ?? null;
        self::assertIsArray($commands);
        $descriptions = array_column($commands, 'description');

        self::assertSame(
            [0, ['version', 'commands'], self::COMMANDS],
            [$exitCode, array_keys($list), array_column($commands, 'name')],
        );
        self::assertCount(count($commands), $descriptions);
        self::assertContainsOnlyString($descriptions);
        self::assertNotContains('', $descriptions);
    }

    public function testAnUnknownCommandIsAnErrorInJson(): void
    {
        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => new Kernel([], $output),
            ['orbel', 'deploy', '--json'],
        );

        self::assertSame(2, $exitCode);
        self::assertSame(['error' => 'Unknown command "deploy": run orbel list.'], Json::decode($printed));
    }

    public function testACommandThatIsNotWrittenWellSaysHow(): void
    {
        $kernel = static fn(Output $output): Kernel => new Kernel([new MakeResourceCommand('/project')], $output);
        $message = 'The name "" is not in PascalCase, or has over 24 characters: '
            . 'orbel make resource Product name:string';

        self::assertSame(
            [2, 'Error: ' . $message . PHP_EOL],
            $this->runKernel($kernel, ['orbel', 'make', 'resource']),
        );
        self::assertSame(
            [2, Json::encode(['error' => $message]) . PHP_EOL],
            $this->runKernel($kernel, ['orbel', 'make', 'resource', '--json']),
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
     * The exit code and the JSON list of the default kernel of a folder without a project.
     *
     * @return array{int, array<mixed>}
     */
    private function defaultList(): array
    {
        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => new Kernel(CommandList::of('/nowhere'), $output),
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
