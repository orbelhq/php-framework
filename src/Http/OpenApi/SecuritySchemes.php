<?php

declare(strict_types=1);

namespace Orbel\Http\OpenApi;

use Orbel\Routing\Route;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Security\ApiKeys\SignedRequests;

/**
 * Says how a caller proves who it is.
 *
 * @internal
 */
final class SecuritySchemes
{
    private const array ALL = [
        'session' => [
            'type' => 'http',
            'scheme' => 'bearer',
            'description' => 'The token that a user receives by signing in.',
        ],
        'apiKey' => [
            'type' => 'http',
            'scheme' => 'bearer',
            'description' => 'An API key, for a program.',
        ],
        'signature' => [
            'type' => 'apiKey',
            'in' => 'header',
            'name' => 'Signature',
            'description' => 'A program signs each request as RFC 9421 says, with hmac-sha256. It signs @method, '
                . '@authority, @path, @query, and each of these headers that it sends: the ones of this document, '
                . 'Content-Type, Content-Digest and If-None-Match. Signature-Input also holds created, keyid and '
                . 'nonce, of 22 to 64 characters. A request with a body has a Content-Digest.',
        ],
    ];

    /** @var array<string, true> */
    private array $used = [];

    /** @return list<array<string, list<string>>|object> one of them is enough, and none is needed when it is empty */
    public function of(Route $route): array
    {
        if ($route->isPublic) {
            return [];
        }

        $names = [
            'session',
            ...(in_array(ApiKeys::class, $route->programs, true) ? ['apiKey'] : []),
            ...(in_array(SignedRequests::class, $route->programs, true) ? ['signature'] : []),
        ];
        $this->used += array_fill_keys($names, true);

        return array_map(static fn(string $name): array => [$name => []], $names);
    }

    /** @return array<string, array<string, string>> the ones that the addresses use, by name */
    public function used(): array
    {
        return array_intersect_key(self::ALL, $this->used);
    }
}
