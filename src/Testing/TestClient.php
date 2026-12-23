<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Orbel\Codec\Json;
use Orbel\Foundation\Application;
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
        return $this->send(new ServerRequest('GET', $uri, $headers));
    }

    /**
     * @param array<mixed> $json the fields of the JSON object sent as the body
     * @param array<string, string> $headers
     */
    public function post(string $uri, array $json = [], array $headers = []): TestResponse
    {
        return $this->send(self::withJson(new ServerRequest('POST', $uri, $headers), $json));
    }

    /**
     * @param array<mixed> $json
     * @param array<string, string> $headers
     */
    public function put(string $uri, array $json = [], array $headers = []): TestResponse
    {
        return $this->send(self::withJson(new ServerRequest('PUT', $uri, $headers), $json));
    }

    /**
     * @param array<mixed> $json
     * @param array<string, string> $headers
     */
    public function patch(string $uri, array $json = [], array $headers = []): TestResponse
    {
        return $this->send(self::withJson(new ServerRequest('PATCH', $uri, $headers), $json));
    }

    /**
     * @param array<string, string> $headers
     */
    public function delete(string $uri, array $headers = []): TestResponse
    {
        return $this->send(new ServerRequest('DELETE', $uri, $headers));
    }

    /**
     * Sends any request, such as a form with a file, to `localhost` unless its URI or a `Host` header names another
     * host. Its query and its cookies are read as PHP does.
     */
    public function send(ServerRequestInterface $request): TestResponse
    {
        $request = $request->hasHeader('Host') ? $request : $request->withHeader('Host', 'localhost');
        parse_str($request->getUri()->getQuery(), $query);
        parse_str(strtr($request->getHeaderLine('Cookie'), ['; ' => '&']), $cookies);

        return new TestResponse($this->app->handle($request->withQueryParams($query)->withCookieParams($cookies)));
    }

    /**
     * @param array<mixed> $json
     */
    private static function withJson(ServerRequestInterface $request, array $json): ServerRequestInterface
    {
        $typed = $request->hasHeader('Content-Type')
            ? $request
            : $request->withHeader('Content-Type', 'application/json');

        return $typed->withBody(Stream::create(Json::encode((object) $json)));
    }
}
