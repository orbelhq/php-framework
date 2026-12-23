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

    /** Where a client goes next, by the status of the success. */
    private const array PLACES = [
        201 => ['Location' => 'The path of what was created.'],
        202 => [
            'Location' => 'The path that tells how the work goes.',
            'Retry-After' => 'The seconds to wait before asking.',
        ],
    ];

    private const string IF_MATCH = 'The ETag of the version that the client read: 412 when it is no '
        . 'longer the current one.';

    private const string IDEMPOTENCY_KEY = 'A new UUID for each operation, and the same one to try it again: '
        . 'the answer is then the first one.';

    private const string REPLAYED = 'true when the answer is the one that the key already got.';

    /**
     * The headers that the request sends.
     *
     * @return list<array<string, mixed>>
     */
    public static function sent(Endpoint $endpoint): array
    {
        $route = $endpoint->route;

        return [
            ...($endpoint->action->takesPrecondition
                ? [self::header('If-Match', self::IF_MATCH, $route->needsPrecondition)]
                : []),
            ...($route->isIdempotent ? [self::header('Idempotency-Key', self::IDEMPOTENCY_KEY, true)] : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function header(string $name, string $description, bool $isRequired): array
    {
        return [
            'name' => $name,
            'in' => 'header',
            'required' => $isRequired,
            'description' => $description,
            'schema' => self::TEXT,
        ];
    }

    /**
     * The headers of the success, by name.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function answered(Endpoint $endpoint): array
    {
        $described = [
            ...(self::hasTag($endpoint) ? ['ETag' => 'The version, for If-Match and If-None-Match.'] : []),
            ...self::PLACES[ResponseSchema::status($endpoint->action)] ?? [],
            ...($endpoint->route->isIdempotent ? ['Idempotent-Replayed' => self::REPLAYED] : []),
            ...$endpoint->route->headers,
        ];

        return array_map(
            static fn(string $text): array => ['description' => $text, 'schema' => self::TEXT],
            $described,
        );
    }

    /**
     * Whether the success names a version: that of a `GET`, of a change or of a creation. An action on a version, such
     * as `POST /orders/{id}/pay`, gives the next one.
     */
    private static function hasTag(Endpoint $endpoint): bool
    {
        $route = $endpoint->route;

        return match (ResponseSchema::status($endpoint->action)) {
            200 => $route->method === 'POST'
                ? $route->needsPrecondition
                : in_array($route->method, ['GET', 'PUT', 'PATCH'], true),
            202 => false,
            default => $endpoint->action->response() !== null,
        };
    }
}
