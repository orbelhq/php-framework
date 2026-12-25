<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use Orbel\Http\HttpException;
use Orbel\Http\JsonResponse;
use Orbel\Http\RequestPath;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * What Orbel answers itself, before the middlewares: `/health`, the process answers; `/ready`, so does all that it
 * needs; `/docs` and `/openapi.json` in debug; `400` to a malformed `Host`, and `421` to a host that is not one of the
 * API.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class EntryPoints
{
    /**
     * @param Hosts|null $hosts those of the API, or null when it answers any host
     * @param ApiDocs|null $docs null out of debug
     */
    public function __construct(private Readiness $readiness, private ?Hosts $hosts, private ?ApiDocs $docs) {}

    /**
     * @return ResponseInterface|null null for a request of the routes
     *
     * @throws HttpException 400 for a malformed `Host`, 421 for another host, 405 for a method that these paths do not
     *     take, 503 when the API is not ready
     */
    public function answer(ServerRequestInterface $request): ?ResponseInterface
    {
        self::checkHost($request);

        return match (self::path($request)) {
            '/health' => self::read($request, static fn(): ResponseInterface => self::isWell()),
            '/ready' => self::read($request, $this->ready(...)),
            default => $this->documented($request),
        };
    }

    /**
     * The path of the request, whose last slash counts for nothing here: `/health/` is `/health`.
     */
    public static function path(ServerRequestInterface $request): string
    {
        $path = RequestPath::of($request);

        return str_ends_with($path, '/') ? substr($path, 0, -1) : $path;
    }

    private function documented(ServerRequestInterface $request): ?ResponseInterface
    {
        $this->checkOwnHost($request);
        $page = $this->docs?->answer(self::path($request));

        return $page === null ? null : self::read($request, static fn(): ResponseInterface => $page);
    }

    /**
     * @param Closure(): ResponseInterface $answer
     */
    private static function read(ServerRequestInterface $request, Closure $answer): ResponseInterface
    {
        $method = $request->getMethod();

        return in_array($method, ['GET', 'HEAD'], true)
            ? $answer()
            : RouteHandler::unanswered($method, ['Allow' => 'GET, HEAD, OPTIONS']);
    }

    private static function checkHost(ServerRequestInterface $request): void
    {
        if (!Hosts::isWellFormed($request->getHeaderLine('Host'))) {
            throw new HttpException(400, 'The Host header is malformed.');
        }
    }

    /**
     * @param array<string, string> $details
     */
    private static function isWell(array $details = []): ResponseInterface
    {
        return JsonResponse::ok(['status' => 'ok', ...$details])->withHeader('Cache-Control', 'no-store');
    }

    /**
     * A load balancer sends requests to an instance only while it is ready.
     */
    private function ready(): ResponseInterface
    {
        $state = $this->readiness->check();

        return self::isWell($state === DatabaseState::READ_ONLY ? ['database' => $state] : []);
    }

    /**
     * The host is always checked in debug, where another site could read `/docs` and the errors; out of debug, when
     * `APP_HOSTS` is set.
     *
     * @throws HttpException 421
     */
    private function checkOwnHost(ServerRequestInterface $request): void
    {
        if ($this->hosts?->own($request->getHeaderLine('Host')) === false) {
            throw new HttpException(421, 'This API does not answer this host.');
        }
    }
}
