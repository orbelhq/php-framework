<?php

declare(strict_types=1);

namespace Orbel\Http;

use Nyholm\Psr7\Stream;
use Orbel\Filesystem\Blocks;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The largest body that a request may have, whoever reads it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class BodyLimit
{
    /**
     * The request, whose body has this number of bytes or less. One that does not tell its size is read first, up to
     * the limit, and kept.
     *
     * @param int|null $limit null when the route sets none
     *
     * @throws HttpException 413 when the body is larger, or is a form that PHP dropped
     */
    public static function on(ServerRequestInterface $request, ?int $limit): ServerRequestInterface
    {
        self::refuseDroppedForm($request);

        return $limit === null ? $request : self::within($request, $limit);
    }

    /**
     * PHP gives a form larger than its `post_max_size` without a field nor a file: a route would ask for those that the
     * client did send.
     */
    private static function refuseDroppedForm(ServerRequestInterface $request): void
    {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));
        $isDropped = $limit > 0
            && (int) $request->getHeaderLine('Content-Length') > $limit
            && self::isEmptyForm($request);

        if ($isDropped) {
            throw self::tooLarge($limit);
        }
    }

    private static function isEmptyForm(ServerRequestInterface $request): bool
    {
        return $request->getMethod() === 'POST'
            && str_starts_with(strtolower($request->getHeaderLine('Content-Type')), 'multipart/form-data')
            && ($request->getParsedBody() ?? []) === []
            && $request->getUploadedFiles() === [];
    }

    private static function within(ServerRequestInterface $request, int $limit): ServerRequestInterface
    {
        $size = self::size($request);

        if ($size === null) {
            return $request->withBody(Stream::create(self::read($request, $limit)));
        }

        return $size > $limit ? throw self::tooLarge($limit) : $request;
    }

    /**
     * The whole body of a request: a larger one is never read to its end.
     *
     * @throws HttpException 413 when the body is larger
     */
    public static function read(ServerRequestInterface $request, int $limit): string
    {
        $body = Blocks::head($request->getBody(), $limit + 1);

        return strlen($body) > $limit ? throw self::tooLarge($limit) : $body;
    }

    /**
     * The size that the client declares or that the body has, the larger one; null when neither tells. A body that
     * arrives says 0 of itself.
     */
    private static function size(ServerRequestInterface $request): ?int
    {
        $declared = $request->getHeaderLine('Content-Length');
        $actual = (int) $request->getBody()->getSize();

        return $declared === '' && $actual === 0 ? null : max((int) $declared, $actual);
    }

    private static function tooLarge(int $limit): HttpException
    {
        return new HttpException(413, sprintf('The request body is larger than %d bytes.', $limit));
    }
}
