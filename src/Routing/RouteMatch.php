<?php

declare(strict_types=1);

namespace Orbel\Routing;

/**
 * The routes of the path of a request, by method, and the parts of that path.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RouteMatch
{
    /**
     * @param non-empty-array<string, Endpoint> $endpoints
     * @param list<string> $parts
     */
    public function __construct(public array $endpoints, public array $parts) {}

    /**
     * The endpoint of a method; `HEAD` is answered by the `GET`.
     */
    public function endpoint(string $method): ?Endpoint
    {
        return $this->endpoints[$method === 'HEAD' ? 'GET' : $method] ?? null;
    }

    /**
     * What a method without an endpoint is told: the methods of the path in `Allow`, and the body that its `PATCH`
     * takes in `Accept-Patch` (RFC 5789 §3.1).
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        $patch = $this->endpoints['PATCH'] ?? null;

        return ['Allow' => $this->allowed()] + ($patch === null ? [] : ['Accept-Patch' => $patch->mediaTypes()]);
    }

    /**
     * Its methods, `HEAD` beside `GET`, and `OPTIONS`.
     */
    private function allowed(): string
    {
        $methods = [...array_keys($this->endpoints), ...isset($this->endpoints['GET']) ? ['HEAD'] : [], 'OPTIONS'];
        sort($methods);

        return implode(', ', $methods);
    }
}
