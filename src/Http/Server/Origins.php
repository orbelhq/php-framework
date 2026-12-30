<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use InvalidArgumentException;
use Orbel\Http\Message\Request;
use Orbel\Http\Message\Response;
use Orbel\Routing\Route;
use Uri\WhatWg\Url;

/**
 * The websites that can call the API from a browser: the CORS protocol of the Fetch standard (P15).
 *
 * @internal
 */
final readonly class Origins
{
    private const array REQUEST_HEADERS = [
        'Authorization', 'Content-Type', 'Idempotency-Key', 'If-Match', 'X-Request-Id', 'traceparent',
    ];

    /** @param list<string> $allowed */
    private function __construct(private array $allowed) {}

    /** @param list<string> $websites as a browser writes them */
    public static function of(array $websites): self
    {
        foreach ($websites as $website) {
            if (!self::isOrigin($website)) {
                throw new InvalidArgumentException(
                    "ALLOWED_ORIGINS holds \"{$website}\". Write each website as a browser does, "
                    . 'such as https://shop.example.com, with commas between them (P15).',
                );
            }
        }

        return new self($websites);
    }

    /** A browser compares the text: a page, a usual port or a capital letter would never be the same. */
    private static function isOrigin(string $given): bool
    {
        $url = Url::parse($given);

        return $url !== null
            && in_array($url->getScheme(), ['http', 'https'], true)
            && $url->getUsername() === null
            && !str_contains($given, '*')
            && $url->toAsciiString() === "{$given}/";
    }

    /** A browser asks first, before it sends the request of a website. */
    public function isPreflight(Request $request): bool
    {
        return $request->method === 'OPTIONS'
            && $request->header('Access-Control-Request-Method') !== ''
            && $this->allows($request);
    }

    /** @param list<Route> $routes the ones of the address */
    public static function preflight(array $routes): Response
    {
        $ofTheRoutes = array_map(array_values(...), array_column($routes, 'headers'));

        return new Response(204, headers: [
            'Access-Control-Allow-Methods' => implode(', ', array_column($routes, 'method')),
            'Access-Control-Allow-Headers'
                => implode(', ', array_unique(array_merge(self::REQUEST_HEADERS, ...$ofTheRoutes))),
        ]);
    }

    /**
     * @param list<string> $names the headers of the answer: a browser hides those that are not said
     * @return array<string, string>
     */
    public function headers(Request $request, array $names): array
    {
        if ($this->allowed === []) {
            return [];
        }

        return $this->allows($request) ? [
            'Vary' => 'Origin',
            'Access-Control-Allow-Origin' => $request->header('Origin'),
            'Access-Control-Expose-Headers' => implode(', ', $names),
        ] : ['Vary' => 'Origin'];
    }

    private function allows(Request $request): bool
    {
        return in_array($request->header('Origin'), $this->allowed, true);
    }
}
