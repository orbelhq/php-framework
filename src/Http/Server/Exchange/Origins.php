<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Exchange;

use InvalidArgumentException;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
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
        'Authorization', 'Content-Type', 'Idempotency-Key', 'If-Match', 'If-None-Match', 'X-Request-Id', 'traceparent',
    ];

    private const array READABLE_HEADERS = [
        'ETag', 'Location', 'Retry-After', 'RateLimit', 'RateLimit-Policy', 'X-Request-Id',
        'Content-Disposition', 'Deprecation', 'Sunset', 'Link',
    ];

    private const int PREFLIGHT_SECONDS = 600;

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
    public static function preflight(array $routes): OutgoingResponse
    {
        $ofTheRoutes = array_map(array_values(...), array_column($routes, 'headers'));

        return self::preflightFor(array_column($routes, 'method'), array_merge(...$ofTheRoutes));
    }

    /**
     * @param list<string> $methods
     * @param list<string> $headers the ones that this address reads, with the ones of the core
     */
    public static function preflightFor(array $methods, array $headers): OutgoingResponse
    {
        return new OutgoingResponse(204, headers: [
            'Access-Control-Allow-Methods' => implode(', ', $methods),
            'Access-Control-Allow-Headers' => implode(', ', array_unique([...self::REQUEST_HEADERS, ...$headers])),
            'Access-Control-Max-Age' => (string) self::PREFLIGHT_SECONDS,
        ]);
    }

    /**
     * A browser hides from a website the headers that are not said.
     *
     * @param array<string, string> $headers the ones of the answer
     * @return array<string, string>
     */
    public function addTo(array $headers, Request $request): array
    {
        if ($this->allowed === []) {
            return $headers;
        }

        $vary = array_change_key_case($headers)['vary'] ?? '';
        $named = [...$headers, 'Vary' => $vary === '' ? 'Origin' : "{$vary}, Origin"];

        return $this->allows($request) ? [
            ...$named,
            'Access-Control-Allow-Origin' => $request->header('Origin'),
            'Access-Control-Expose-Headers' => self::readable(array_keys($headers)),
        ] : $named;
    }

    /** @param list<string> $names the headers of the answer, with the ones that a middleware adds */
    private static function readable(array $names): string
    {
        $known = array_map(strtolower(...), self::READABLE_HEADERS);
        $added = array_filter($names, static fn(string $name): bool => !OutgoingResponse::isOfTheCore($name)
            && !in_array(strtolower($name), [...$known, 'vary'], true));

        return implode(', ', [...self::READABLE_HEADERS, ...$added]);
    }

    public function allows(Request $request): bool
    {
        return in_array($request->header('Origin'), $this->allowed, true);
    }
}
