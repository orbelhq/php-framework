<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Database\Database;
use Orbel\Http\HttpException;
use Orbel\Http\JsonResponse;
use PDOException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * What Orbel answers itself, before the middlewares: `/health`, the process answers; `/ready`, its database does too;
 * `/docs` and `/openapi.json` in debug; `400` to a malformed `Host`, and `421` to a host that is not one of the API.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class EntryPoints
{
    private ApiDocs $docs;

    public function __construct(private Application $app)
    {
        $this->docs = new ApiDocs($app);
    }

    /**
     * @return ResponseInterface|null null for a request of the routes
     *
     * @throws HttpException 400 for a malformed `Host`, 421 for another
     *     host, 503 when the database is not ready
     */
    public function answer(ServerRequestInterface $request): ?ResponseInterface
    {
        self::checkHost($request);
        $path = in_array($request->getMethod(), ['GET', 'HEAD'], true) ? $request->getUri()->getPath() : '';

        return match ($path) {
            '/health' => self::isWell(),
            '/ready' => $this->ready(),
            default => $this->documented($request, $path),
        };
    }

    private function documented(ServerRequestInterface $request, string $path): ?ResponseInterface
    {
        $this->checkOwnHost($request);

        return $this->docs->answer($path);
    }

    private static function checkHost(ServerRequestInterface $request): void
    {
        if (!Hosts::isWellFormed($request->getHeaderLine('Host'))) {
            throw new HttpException(400, 'The Host header is malformed.');
        }
    }

    private static function isWell(): ResponseInterface
    {
        return JsonResponse::ok(['status' => 'ok'])->withHeader('Cache-Control', 'no-store');
    }

    /**
     * A load balancer sends requests to an instance only while its database answers, with the table of the
     * idempotency keys when a route needs it: PHP-FPM has no other start that would miss it.
     */
    private function ready(): ResponseInterface
    {
        try {
            $this->app->container->make(Database::class)->select('SELECT 1');
            $this->app->checkKeys();
        } catch (PDOException $error) {
            throw new HttpException(503, 'The database does not answer.')->causedBy($error);
        }

        return self::isWell();
    }

    /**
     * The host is always checked in debug, where another site could read `/docs` and the errors; out of debug, when
     * `APP_HOSTS` is set.
     *
     * @throws HttpException 421
     */
    private function checkOwnHost(ServerRequestInterface $request): void
    {
        $hosts = $this->app->container->make(Hosts::class);
        $isChecked = $this->app->isDebug || $hosts->listed !== [];

        if ($isChecked && !$hosts->own($request->getHeaderLine('Host'))) {
            throw new HttpException(421, 'This API does not answer this host.');
        }
    }
}
