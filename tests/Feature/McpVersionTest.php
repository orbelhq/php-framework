<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\Api;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The versions of the protocol on `POST /mcp`: the headers of a request say what its body does.
 */
final class McpVersionTest extends TestCase
{
    private const string CURRENT = '2026-07-28';

    private const string VERSION = 'MCP-Protocol-Version';

    /**
     * @param array<string, string> $headers
     */
    #[TestWith([[self::VERSION => self::CURRENT, 'Mcp-Method' => 'ping'], 200, null])]
    #[TestWith([[self::VERSION => self::CURRENT, 'Mcp-Method' => '=?base64?cGluZw==?='], 200, null])]
    #[TestWith([[self::VERSION => self::CURRENT, 'Mcp-Method' => '=?base64?_?='], 400, -32020])]
    #[TestWith([[self::VERSION => self::CURRENT, 'Mcp-Method' => 'x=?base64?cGluZw==?='], 400, -32020])]
    #[TestWith([[self::VERSION => self::CURRENT, 'Mcp-Method' => 'tools/call'], 400, -32020])]
    #[TestWith([[self::VERSION => self::CURRENT], 400, -32020])]
    #[TestWith([[self::VERSION => '2025-11-25', 'Mcp-Method' => 'ping'], 400, -32020])]
    #[TestWith([[], 400, -32020])]
    public function testTheHeadersSayWhatTheBodyDoes(array $headers, int $status, ?int $error): void
    {
        self::assertAnswer([$status, $error], self::send(self::message('ping'), $headers));
    }

    /**
     * @param array<string, string> $headers
     */
    #[TestWith([[], 400, -32020])]
    #[TestWith([['Mcp-Name' => 'other'], 400, -32020])]
    #[TestWith([['Mcp-Name' => 'get_ping'], 200, null])]
    public function testACallNamesItsTool(array $headers, int $status, ?int $error): void
    {
        $sent = $headers + [self::VERSION => self::CURRENT, 'Mcp-Method' => 'tools/call'];

        self::assertAnswer([$status, $error], self::send(self::message('tools/call', ['name' => 'get_ping']), $sent));
    }

    public function testAVersionThatTheServerDoesNotSpeakIsRefused(): void
    {
        $meta = ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '1999-01-01']];
        $refused = self::send(self::message('ping', $meta), [self::VERSION => '1999-01-01']);

        self::assertAnswer([400, -32022], $refused);
        $refused->assertJsonPath('error.data.requested', '1999-01-01');
        $refused->assertJsonPath('error.data.supported.0', self::CURRENT);
    }

    public function testTheCurrentVersionNeedsTheCapabilitiesOfTheClient(): void
    {
        $meta = ['_meta' => ['io.modelcontextprotocol/protocolVersion' => self::CURRENT]];
        $headers = [self::VERSION => self::CURRENT, 'Mcp-Method' => 'ping'];

        self::send(self::message('ping', $meta), $headers)->assertStatus(400)->assertJsonPath('error', [
            'code' => -32602,
            'message' => '_meta must hold io.modelcontextprotocol/clientCapabilities.',
        ]);
    }

    /**
     * @param array<string, string> $headers
     */
    #[TestWith([[], 200, null])]
    #[TestWith([[self::VERSION => '2025-06-18'], 200, null])]
    #[TestWith([[self::VERSION => self::CURRENT], 400, -32602])]
    #[TestWith([[self::VERSION => '1999-01-01'], 400, -32022])]
    public function testAClientOfAnOlderVersionSaysItInAHeaderIfAtAll(array $headers, int $status, ?int $error): void
    {
        self::assertAnswer([$status, $error], self::send(self::message('ping', ['_meta' => []]), $headers));
    }

    #[TestWith(['server/discover', 400, -32602])]
    #[TestWith(['resources/list', 404, -32601])]
    #[TestWith(['tools/call', 200, -32602])]
    public function testAnErrorHasItsStatus(string $method, int $status, int $error): void
    {
        self::assertAnswer([$status, $error], self::send(self::message($method, ['_meta' => 'none'])));
    }

    public function testARefusedHeaderIsNamed(): void
    {
        $refused = self::send(self::message('ping'), [self::VERSION => self::CURRENT]);

        $refused->assertHeader('Content-Type', 'application/json');
        $refused->assertJsonPath('error.message', 'Mcp-Method is missing or does not match the body.');
    }

    public function testTheCapabilityOfTheToolsIsAnObject(): void
    {
        $answer = self::send(self::message('initialize', ['_meta' => []]));

        self::assertStringContainsString('"capabilities":{"tools":{}}', (string) $answer->response->getBody());
    }

    public function testWhatIsNoMessageAnswers400(): void
    {
        self::assertAnswer([400, -32600], self::send(['jsonrpc' => '2.0', 'id' => 1]));
        self::assertAnswer([400, -32600], self::send(['jsonrpc' => '1.0', 'id' => 1, 'method' => 'ping']));
    }

    #[TestWith([null])]
    #[TestWith([1.5])]
    #[TestWith([true])]
    #[TestWith([['a' => 1]])]
    public function testAnIdIsATextOrAnInteger(mixed $id): void
    {
        self::assertAnswer([400, -32600], self::send(['id' => $id] + self::message('tools/list')));
    }

    public function testTheAnswerHasTheIdOfTheMessage(): void
    {
        self::send(['id' => 'seven'] + self::message('ping'))->assertJsonPath('id', 'seven');
    }

    /**
     * @param array{int, int|null} $expected the status, and the code of the error if any
     */
    private static function assertAnswer(array $expected, TestResponse $answer): void
    {
        $error = $answer->json()['error'] ?? null;

        self::assertSame($expected, [$answer->status(), is_array($error) ? $error['code'] ?? null : null]);
    }

    /**
     * A message that says the current version in its body, unless its parameters say another thing.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private static function message(string $method, array $params = []): array
    {
        $meta = ['_meta' => [
            'io.modelcontextprotocol/protocolVersion' => self::CURRENT,
            'io.modelcontextprotocol/clientCapabilities' => [],
        ]];

        return ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params + $meta];
    }

    /**
     * @param array<string, mixed> $message
     * @param array<string, string> $headers
     */
    private static function send(array $message, array $headers = []): TestResponse
    {
        $app = Api::of([Route::get('/ping', static fn(): array => [])->mcp()]);

        return new TestClient($app)->post('/mcp', $message, $headers);
    }
}
