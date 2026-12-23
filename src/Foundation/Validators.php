<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Http\ETag;
use Orbel\Http\Response;
use Orbel\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The `ETag` of what a route shows (RFC 9110 §8.8.3): the version that the response names, or, after a change or a
 * creation, the tag that a `GET` of the resource gives, so that the client changes it again without reading it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Validators
{
    public function __construct(private Router $router) {}

    /**
     * The response with its tag, when it shows a resource.
     *
     * @param Response<covariant object> $shown
     */
    public function given(
        ServerRequestInterface $request,
        ResponseInterface $response,
        Response $shown,
    ): ResponseInterface {
        $resource = self::resource($request, $response);
        $tag = $resource === null ? null : $shown->tag() ?? $this->read($resource, $response, $shown);

        return $tag === null ? $response : $response->withHeader('ETag', $tag);
    }

    /**
     * The request, at the path of the resource that the response shows: that of its `Location` once created. Null for
     * the answer of any other `POST` or of a `DELETE`, which is no version of its path.
     */
    private static function resource(
        ServerRequestInterface $request,
        ResponseInterface $response,
    ): ?ServerRequestInterface {
        if ($response->getStatusCode() === 201) {
            return $request->withUri($request->getUri()->withPath($response->getHeaderLine('Location')));
        }

        return in_array($request->getMethod(), ['POST', 'DELETE'], true) ? null : $request;
    }

    /**
     * The tag of the body, when a `GET` of the path shows the same response. Null when it shows another one, and for a
     * `GET` itself, whose tag `HttpSemantics` reads.
     *
     * @param Response<covariant object> $shown
     */
    private function read(
        ServerRequestInterface $request,
        ResponseInterface $response,
        Response $shown,
    ): ?string {
        $get = in_array($request->getMethod(), ['GET', 'HEAD'], true)
            ? null
            : $this->router->find($request)?->endpoint('GET');

        return $get?->action->answer === $shown::class ? ETag::of($response) : null;
    }
}
