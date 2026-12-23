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
     * What the path answers, for `Allow`: its methods, `HEAD` beside `GET`, and `OPTIONS`.
     */
    public function allowed(): string
    {
        $methods = [...array_keys($this->endpoints), ...isset($this->endpoints['GET']) ? ['HEAD'] : [], 'OPTIONS'];
        sort($methods);

        return implode(', ', $methods);
    }
}
