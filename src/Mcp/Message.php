<?php

declare(strict_types=1);

namespace Orbel\Mcp;

use JsonException;
use Orbel\Codec\Json;
use stdClass;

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
    private function __construct(public int|string $id, public string $method, public array $params) {}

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

        return $message instanceof stdClass && ($message->jsonrpc ?? null) === '2.0'
            ? self::of((array) $message)
            : throw self::invalid();
    }

    /**
     * @param array<mixed> $message
     *
     * @throws Refusal when it names no method, or its id is neither a text nor an integer
     */
    private static function of(array $message): ?self
    {
        $method = $message['method'] ?? null;

        if (!is_string($method)) {
            throw self::invalid();
        }

        return array_key_exists('id', $message)
            ? new self(self::id($message['id']), $method, self::object($message, 'params'))
            : null;
    }

    private static function id(mixed $id): int|string
    {
        return is_int($id) || is_string($id) ? $id : throw self::invalid();
    }

    private static function invalid(): Refusal
    {
        return new Refusal('Invalid request', Refusal::INVALID_REQUEST);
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

        return $value instanceof stdClass ? (array) $value : [];
    }

    /**
     * A field that the protocol defines in the `_meta` of the parameters.
     */
    public function meta(string $name): mixed
    {
        return self::object($this->params, '_meta')['io.modelcontextprotocol/' . $name] ?? null;
    }
}
