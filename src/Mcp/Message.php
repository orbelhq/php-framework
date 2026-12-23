<?php

declare(strict_types=1);

namespace Orbel\Mcp;

use JsonException;
use Orbel\Codec\Json;

/**
 * A JSON-RPC 2.0 request of a client: `{"jsonrpc": "2.0", "id": 1, "method": "..."}`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Message
{
    /**
     * @param array<mixed> $params
     */
    private function __construct(public mixed $id, public string $method, public array $params) {}

    /**
     * Reads a message as sent.
     *
     * @return self|null null for a notification, which gets no answer
     *
     * @throws Refusal when it is not JSON, is nested too deep, or is no message
     */
    public static function parse(string $json): ?self
    {
        try {
            $message = Json::parseInput($json);
        } catch (JsonException) {
            throw new Refusal('Parse error', Refusal::PARSE_ERROR);
        }

        return is_array($message) && ($message['jsonrpc'] ?? null) === '2.0'
            ? self::of($message)
            : throw new Refusal('Invalid request', Refusal::INVALID_REQUEST);
    }

    /**
     * @param array<mixed> $message
     *
     * @throws Refusal when it names no method
     */
    private static function of(array $message): ?self
    {
        $method = $message['method'] ?? null;

        if (!is_string($method)) {
            throw new Refusal('Invalid request', Refusal::INVALID_REQUEST);
        }

        return array_key_exists('id', $message)
            ? new self($message['id'], $method, self::object($message, 'params'))
            : null;
    }

    /**
     * An object inside another one, empty when the client left it out or sent another value.
     *
     * @param array<mixed> $values
     *
     * @return array<mixed>
     */
    public static function object(array $values, string $name): array
    {
        $value = $values[$name] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * A field that the protocol defines in the `_meta` of the parameters.
     */
    public function meta(string $name): mixed
    {
        return self::object($this->params, '_meta')['io.modelcontextprotocol/' . $name] ?? null;
    }
}
