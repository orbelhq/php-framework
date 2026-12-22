<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Nyholm\Psr7\ServerRequest;
use Orbel\Foundation\Application;
use Orbel\Http\Json;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Sends requests to the application in memory, without a server.
 */
final readonly class TestClient
{
    public function __construct(private Application $app) {}

    /**
     * @param array<string, string> $headers
     */
    public function get(string $uri, array $headers = []): TestResponse
    {
        return $this->request('GET', $uri, null, $headers);
    }

    /**
     * @param array<mixed> $json
     * @param array<string, string> $headers
     */
    public function post(string $uri, array $json = [], array $headers = []): TestResponse
    {
        return $this->request('POST', $uri, $json, $headers);
    }

    /**
     * @param array<mixed> $json
     * @param array<string, string> $headers
     */
    public function patch(string $uri, array $json = [], array $headers = []): TestResponse
    {
        return $this->request('PATCH', $uri, $json, $headers);
    }

    /**
     * @param array<string, string> $headers
     */
    public function delete(string $uri, array $headers = []): TestResponse
    {
        return $this->request('DELETE', $uri, null, $headers);
    }

    /**
     * @param array<mixed>|null $json the fields of the JSON object sent as the body: `[]` sends `{}`
     * @param array<string, string> $headers
     */
    public function request(string $method, string $uri, ?array $json = null, array $headers = []): TestResponse
    {
        $body = $json === null ? null : Json::encode((object) $json);
        $headers += $json === null ? [] : ['Content-Type' => 'application/json'];

        $request = self::withHost(new ServerRequest($method, $uri, $headers, $body));
        parse_str($request->getUri()->getQuery(), $query);
        parse_str(strtr($request->getHeaderLine('Cookie'), ['; ' => '&']), $cookies);

        return new TestResponse($this->app->handle($request->withQueryParams($query)->withCookieParams($cookies)));
    }

    /**
     * The request to `localhost`, unless its URI or a `Host` header names another host.
     */
    private static function withHost(ServerRequestInterface $request): ServerRequestInterface
    {
        return $request->hasHeader('Host') ? $request : $request->withHeader('Host', 'localhost');
    }
}
