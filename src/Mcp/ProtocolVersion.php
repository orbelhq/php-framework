<?php

declare(strict_types=1);

namespace Orbel\Mcp;

use Psr\Http\Message\MessageInterface;

/**
 * The versions of the protocol that the server speaks, and what a request says of its own.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ProtocolVersion
{
    /** The version whose requests each carry their own version, in the `_meta` of their parameters. */
    private const string CURRENT = '2026-07-28';

    /** The versions of the clients that agree on theirs with `initialize`, the latest one first. */
    private const array HANDSHAKES = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    /** The versions that the server speaks, the latest one first. */
    public const array ALL = [self::CURRENT, ...self::HANDSHAKES];

    /**
     * The version that answers `initialize`: the one asked for, or the latest one that has this handshake.
     */
    public static function agreed(mixed $requested): string
    {
        return is_string($requested) && in_array($requested, self::HANDSHAKES, true)
            ? $requested
            : self::HANDSHAKES[0];
    }

    /**
     * Checks what a request says of itself. One of an older version says nothing, once `initialize` answered it.
     *
     * @throws Refusal when it misses a field, or asks for a version that the server does not speak
     */
    public static function check(Message $message): void
    {
        $requested = $message->meta('protocolVersion');

        if ($requested === null && $message->method !== 'server/discover') {
            return;
        }

        self::checkField($message, 'protocolVersion');
        self::checkSupported($requested);
        self::checkField($message, 'clientCapabilities');
    }

    /**
     * Checks that the headers of a request say what its body does: a proxy may have trusted them.
     *
     * @throws Refusal when they do not
     */
    public static function checkHeaders(Message $message, MessageInterface $request): void
    {
        $requested = $message->meta('protocolVersion');

        if ($requested === null) {
            self::checkHandshakeClient($request);

            return;
        }

        self::checkHeader($request, 'MCP-Protocol-Version', $requested);
        self::checkSupported($requested);
        self::checkHeader($request, 'Mcp-Method', $message->method);

        if ($message->method === 'tools/call') {
            self::checkHeader($request, 'Mcp-Name', $message->params['name'] ?? null);
        }
    }

    /**
     * A client of an older version repeats in a header the version that it agreed on, if it sends one.
     */
    private static function checkHandshakeClient(MessageInterface $request): void
    {
        $version = $request->hasHeader('MCP-Protocol-Version')
            ? $request->getHeaderLine('MCP-Protocol-Version')
            : self::HANDSHAKES[0];
        self::checkSupported($version);

        if ($version === self::CURRENT) {
            throw self::missing('protocolVersion');
        }
    }

    private static function checkHeader(MessageInterface $request, string $name, mixed $expected): void
    {
        if (!$request->hasHeader($name) || self::decoded($request->getHeaderLine($name)) !== $expected) {
            throw new Refusal($name . ' is missing or does not match the body.', Refusal::HEADER_MISMATCH);
        }
    }

    /**
     * The text of a header: `=?base64?` and `?=` stand around one that it cannot hold as it is.
     */
    private static function decoded(string $header): string
    {
        return preg_match('/^=\?base64\?(.*)\?=\z/', $header, $match) === 1
            ? (string) base64_decode($match[1], true)
            : $header;
    }

    private static function checkSupported(mixed $requested): void
    {
        if (!in_array($requested, self::ALL, true)) {
            throw new Refusal('Unsupported protocol version', Refusal::UNSUPPORTED_VERSION)
                ->with(['supported' => self::ALL, 'requested' => $requested]);
        }
    }

    private static function checkField(Message $message, string $name): void
    {
        if ($message->meta($name) === null) {
            throw self::missing($name);
        }
    }

    private static function missing(string $name): Refusal
    {
        return new Refusal(
            sprintf('_meta must hold io.modelcontextprotocol/%s.', $name),
            Refusal::INVALID_PARAMS,
        );
    }
}
