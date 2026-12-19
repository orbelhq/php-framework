<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Arguments;
use Orbel\Console\Commands\McpCommand;
use Orbel\Console\Output;
use Orbel\Foundation\Application;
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

    /**
     * @param list<array<string, mixed>> $messages
     *
     * @return list<array<mixed>>
     */
    private function exchange(array $messages): array
    {
        $input = fopen('php://memory', 'w+');
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($input);
        self::assertIsResource($output);
        fwrite($input, implode(PHP_EOL, array_map(Json::encode(...), $messages)) . PHP_EOL);
        rewind($input);

        $command = new McpCommand(['hello' => new HelloCommand('/project')], $input);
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
