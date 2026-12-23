<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Foundation\Application;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use PHPUnit\Framework\Assert;

/**
 * An AI agent that calls the tools of an API, on `POST /mcp`.
 */
final readonly class ToolClient
{
    private TestClient $client;

    /**
     * @param array<string, string> $headers sent with each message
     */
    public function __construct(Application $app, private array $headers = [])
    {
        $this->client = new TestClient($app);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function send(string $method, array $params = []): TestResponse
    {
        $message = ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params];

        return $this->client->post('/mcp', $message, $this->headers);
    }

    /**
     * @return array<string, array<string, mixed>> the tools by name
     */
    public function tools(): array
    {
        $listed = $this->send('tools/list')->assertOk()->json()['result'] ?? null;
        $tools = is_array($listed) ? $listed['tools'] ?? null : null;
        Assert::assertIsList($tools);

        /** @var array<string, array<string, mixed>> */
        return array_column($tools, null, 'name');
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{content: list<array{type: string, text: string}>, isError: bool, structuredContent?: array<mixed>}
     */
    public function call(string $tool, array $arguments = []): array
    {
        /** @var array{result: array{content: list<array{type: string, text: string}>, isError: bool}} $answer */
        $answer = $this->send('tools/call', ['name' => $tool, 'arguments' => $arguments])->assertOk()->json();

        return $answer['result'];
    }
}
