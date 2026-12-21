<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Commands\McpCommand;
use Orbel\Console\Commands\RoutesCommand;
use Orbel\Console\Output;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Foundation\AppLoader;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\HelloCommand;
use PHPUnit\Framework\TestCase;

final class McpCommandTest extends TestCase
{
    public function testInitializeAnswersWithTheRequestedVersionAndTheTools(): void
    {
        $responses = $this->exchange([
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18']],
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
        ]);

        self::assertCount(2, $responses);
        self::assertSame(
            [
                'protocolVersion' => '2025-06-18',
                'capabilities' => ['tools' => []],
                'serverInfo' => ['name' => 'orbel', 'version' => Application::VERSION],
            ],
            $responses[0]['result'],
        );
        self::assertSame(
            [
                'tools' => [
                    [
                        'name' => 'hello',
                        'description' => 'Say hello',
                        'inputSchema' => ['type' => 'object', 'properties' => []],
                    ],
                ],
            ],
            $responses[1]['result'],
        );
    }

    public function testAnUnknownProtocolVersionGetsTheLatestOne(): void
    {
        $responses = $this->exchange(
            [
                [
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'method' => 'initialize',
                    'params' => ['protocolVersion' => '1999-01-01'],
                ],
            ],
        );

        self::assertSame(
            [
                'protocolVersion' => '2025-11-25',
                'capabilities' => ['tools' => []],
                'serverInfo' => ['name' => 'orbel', 'version' => Application::VERSION],
            ],
            $responses[0]['result'],
        );
    }

    public function testCallingAToolReturnsWhatTheCommandPrints(): void
    {
        $responses = $this->exchange(
            [['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => 'hello']]],
        );

        self::assertSame(
            [
                'jsonrpc' => '2.0',
                'id' => 7,
                'result' => ['content' => [['type' => 'text', 'text' => 'Hello from /project']], 'isError' => false],
            ],
            $responses[0],
        );
    }

    public function testUnknownMethodsAndToolsAreErrors(): void
    {
        $responses = $this->exchange([
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'resources/list'],
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'deploy']],
        ]);

        self::assertSame(['code' => -32601, 'message' => 'Method not found: resources/list'], $responses[0]['error']);
        self::assertSame(['code' => -32602, 'message' => 'Unknown tool'], $responses[1]['error']);
    }

    public function testAToolThatThrowsReturnsItsErrorAndAnInvalidLineIsRejected(): void
    {
        $project = sys_get_temp_dir() . '/orbel-mcp-' . bin2hex(random_bytes(4));
        mkdir($project . '/bootstrap', recursive: true);
        file_put_contents($project . '/bootstrap/app.php', "<?php return 'not an application';");
        $tools = ['routes' => new RoutesCommand(new AppLoader($project))];

        $responses = $this->exchange(
            [
                ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'routes']],
                'not json',
                ['id' => 4, 'method' => 'tools/list'],
            ],
            $tools,
        );
        Folders::remove($project);

        $error = Json::encode(['error' => 'bootstrap/app.php must return an Orbel\\Foundation\\Application.']);
        self::assertSame(
            ['content' => [['type' => 'text', 'text' => $error]], 'isError' => true],
            $responses[0]['result'],
        );
        self::assertSame(
            ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']],
            $responses[1],
        );
        self::assertSame(
            ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Invalid request']],
            $responses[2],
        );
    }

    /**
     * @param list<array<string, mixed>|string> $messages a string is sent as is
     * @param array<string, Command> $tools
     *
     * @return list<array<mixed>>
     */
    private function exchange(array $messages, array $tools = []): array
    {
        $input = fopen('php://memory', 'w+');
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($input);
        self::assertIsResource($output);
        $encode = static fn(array|string $message): string => is_string($message) ? $message : Json::encode($message);
        fwrite($input, implode(PHP_EOL, array_map($encode, $messages)) . PHP_EOL);
        rewind($input);

        $command = new McpCommand($tools === [] ? ['hello' => new HelloCommand('/project')] : $tools, $input);
        $exitCode = $command->run(Arguments::parse([]), new Output($output));
        rewind($output);
        $lines = array_filter(
            explode(PHP_EOL, (string) stream_get_contents($output)),
            static fn(string $line): bool => $line !== '',
        );

        self::assertSame(0, $exitCode);

        return array_values(array_map(Json::decode(...), $lines));
    }
}
