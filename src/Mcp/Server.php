<?php

declare(strict_types=1);

namespace Orbel\Mcp;

/**
 * Answers the JSON-RPC 2.0 messages of the Model Context Protocol, whatever the transport.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Server
{
    private const array PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(private string $version, private Tools $tools) {}

    /**
     * @return array{content: list<array{type: string, text: string}>, isError: bool}
     */
    public static function text(string $text, bool $isError = false): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
    }

    /**
     * Answers a JSON-RPC message as sent: text that is not JSON is a parse error (-32700).
     *
     * @return array<string, mixed>|null null for a notification, which gets no response
     */
    public function answer(string $json): ?array
    {
        $message = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return self::error(null, -32700, 'Parse error');
        }

        return $this->respond($message);
    }

    /**
     * @param mixed $message a decoded JSON-RPC message
     *
     * @return array<string, mixed>|null null for a notification, which gets no response
     */
    public function respond(mixed $message): ?array
    {
        if (!self::isMessage($message)) {
            return self::error(null, -32600, 'Invalid request');
        }

        if (!array_key_exists('id', $message)) {
            return null;
        }

        $params = is_array($message['params'] ?? null) ? $message['params'] : [];
        $result = match ($message['method']) {
            'initialize' => $this->initialize($params),
            'ping' => (object) [],
            'tools/list' => ['tools' => $this->tools->list()],
            'tools/call' => $this->call($params),
            default => null,
        };

        if ($result === null) {
            return $message['method'] === 'tools/call'
                ? self::error($message['id'], -32602, 'Unknown tool')
                : self::error($message['id'], -32601, 'Method not found: ' . $message['method']);
        }

        return ['jsonrpc' => '2.0', 'id' => $message['id'], 'result' => $result];
    }

    /**
     * @param array<mixed> $params
     *
     * @return array<string, mixed>
     */
    private function initialize(array $params): array
    {
        $requested = $params['protocolVersion'] ?? null;
        $supported = in_array($requested, self::PROTOCOL_VERSIONS, true);

        return [
            'protocolVersion' => $supported ? $requested : self::PROTOCOL_VERSIONS[0],
            'capabilities' => ['tools' => (object) []],
            'serverInfo' => ['name' => 'orbel', 'version' => $this->version],
        ];
    }

    /**
     * @param array<mixed> $params
     *
     * @return array<string, mixed>|null
     */
    private function call(array $params): ?array
    {
        $name = $params['name'] ?? null;
        $arguments = $params['arguments'] ?? [];

        return is_string($name) ? $this->tools->call($name, is_array($arguments) ? $arguments : []) : null;
    }

    /**
     * A JSON-RPC 2.0 request or notification: `{"jsonrpc": "2.0", "method": "..."}`.
     *
     * @phpstan-assert-if-true array{method: string, id?: mixed, params?: mixed, jsonrpc: '2.0'} $message
     */
    private static function isMessage(mixed $message): bool
    {
        return is_array($message) && ($message['jsonrpc'] ?? null) === '2.0' && is_string($message['method'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private static function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
