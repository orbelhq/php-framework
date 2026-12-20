<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Commands\MakeResourceCommand;
use Orbel\Console\Commands\RoutesCommand;
use Orbel\Console\Kernel;
use Orbel\Console\Output;
use Orbel\Foundation\Application;
use Orbel\Foundation\AppLoader;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\HelloCommand;
use PHPUnit\Framework\TestCase;

final class KernelTest extends TestCase
{
    public function testRoutesAreListedAsJson(): void
    {
        $project = sys_get_temp_dir() . '/orbel-project-' . bin2hex(random_bytes(4));
        mkdir($project . '/routes', recursive: true);
        file_put_contents(
            $project . '/routes/v1.php',
            "<?php \$router->get('/ping', static fn (): array => [])->summary('Ping');",
        );

        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => new Kernel([new RoutesCommand(new AppLoader($project))], $output),
            ['orbel', 'routes', '--json'],
        );

        self::assertSame(0, $exitCode);
        self::assertSame(
            [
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
            ],
            Json::decode($printed),
        );
        unlink($project . '/routes/v1.php');
        rmdir($project . '/routes');
        rmdir($project);
    }

    public function testCommandsDeclaredByInstalledPackagesAreAvailable(): void
    {
        $project = sys_get_temp_dir() . '/orbel-project-' . bin2hex(random_bytes(4));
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
        unlink($project . '/vendor/composer/installed.json');
        rmdir($project . '/vendor/composer');
        rmdir($project . '/vendor');
        rmdir($project);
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
        [$exitCode, $printed] = $this->runKernel(
            static fn(Output $output): Kernel => Kernel::default(sys_get_temp_dir() . '/orbel-none', $output),
            ['orbel', '--json'],
        );
        $list = Json::decode($printed);
        $commands = $list['commands'] ?? null;
        self::assertIsArray($commands);

        self::assertSame(0, $exitCode);
        self::assertNull($list['error'] ?? null);
        self::assertSame(
            [
                'serve', 'up', 'down', 'logs', 'about', 'check', 'routes', 'version:new', 'version:deprecate',
                'migrate', 'migrate:status', 'db:seed', 'cache:clear', 'openapi', 'make:resource', 'make:api',
                'make:controller', 'make:middleware', 'make:command', 'make:test', 'make:migration', 'ai:install',
                'mcp',
            ],
            array_column($commands, 'name'),
        );

        foreach ($commands as $command) {
            self::assertIsArray($command);
            self::assertIsString($command['description'] ?? null);
            self::assertNotSame('', $command['description']);
        }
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
        $message = 'Give a model name in PascalCase: orbel make:resource Product name:string';

        self::assertSame([1, 'Error: ' . $message . PHP_EOL], $this->runKernel($kernel, ['orbel', 'make:resource']));
        self::assertSame(
            [1, Json::encode(['error' => $message]) . PHP_EOL],
            $this->runKernel($kernel, ['orbel', 'make:resource', '--json']),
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
