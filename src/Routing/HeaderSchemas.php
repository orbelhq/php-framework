<?php

declare(strict_types=1);

namespace Orbel\Routing;

/**
 * The headers of a route in the OpenAPI document: those that Orbel reads and sends itself, and those that the route
 * describes.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class HeaderSchemas
{
    private const array TEXT = ['type' => 'string'];

    /**
     * The headers that the request sends.
     *
     * @return list<array<string, mixed>>
     */
    public static function sent(Endpoint $endpoint): array
    {
        return $endpoint->action->takesPrecondition ? [[
            'name' => 'If-Match',
            'in' => 'header',
            'required' => $endpoint->route->needsPrecondition,
            'description' => 'The ETag of the version that the client read: 412 when it is no longer the current one.',
            'schema' => self::TEXT,
        ]] : [];
    }

    /**
     * The headers of the success, by name.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function answered(Endpoint $endpoint): array
    {
        $isCreated = ResponseSchema::status($endpoint->action) === 201;
        $described = [
            ...(self::hasTag($endpoint) ? ['ETag' => 'The version, for If-Match and If-None-Match.'] : []),
            ...($isCreated ? ['Location' => 'The path of what was created.'] : []),
            ...$endpoint->route->headers,
        ];

        return array_map(
            static fn(string $text): array => ['description' => $text, 'schema' => self::TEXT],
            $described,
        );
    }

    /**
     * Whether the success names a version: that of a `GET`, of a change or of a creation.
     */
    private static function hasTag(Endpoint $endpoint): bool
    {
        return match (ResponseSchema::status($endpoint->action)) {
            200 => in_array($endpoint->route->method, ['GET', 'PUT', 'PATCH'], true),
            default => $endpoint->action->response() !== null,
        };
    }
}
