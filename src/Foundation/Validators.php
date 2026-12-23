<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Http\ETag;
use Orbel\Http\Response;
use Orbel\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The `ETag` of what a route shows (RFC 9110 §8.8.3), so that the client changes it again without reading it: the
 * version that the response names, or, after a change or a creation, the tag that a `GET` of the resource gives.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Validators
{
    public function __construct(private Router $router) {}

    /**
     * The response with its tag. That of a `DELETE` has none: there is nothing left to change.
     *
     * @param Response<covariant object> $shown
     */
    public function given(
        ServerRequestInterface $request,
        ResponseInterface $response,
        Response $shown,
    ): ResponseInterface {
        $tag = $request->getMethod() === 'DELETE'
            ? null
            : $shown->tag() ?? $this->read($request, $response, $shown);

        return $tag === null ? $response : $response->withHeader('ETag', $tag);
    }

    /**
     * The tag of the body, when a `GET` of the resource shows the same response. Null when it shows another one.
     *
     * @param Response<covariant object> $shown
     */
    private function read(
        ServerRequestInterface $request,
        ResponseInterface $response,
        Response $shown,
    ): ?string {
        $resource = self::resource($request, $response);
        $get = $resource === null ? null : $this->router->find($resource)?->endpoint('GET');

        return $get?->action->answer === $shown::class ? ETag::of($response) : null;
    }

    /**
     * The request, at the path of the resource that was written: that of its `Location` once created. Null for any
     * other `POST`, whose body is no version of its path, and for a `GET`, whose tag `HttpSemantics` reads.
     */
    private static function resource(
        ServerRequestInterface $request,
        ResponseInterface $response,
    ): ?ServerRequestInterface {
        return match (true) {
            $response->getStatusCode() === 201
                => $request->withUri($request->getUri()->withPath($response->getHeaderLine('Location'))),
            in_array($request->getMethod(), ['PUT', 'PATCH'], true) => $request,
            default => null,
        };
    }
}
