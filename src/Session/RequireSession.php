<?php

declare(strict_types=1);

namespace Orbel\Session;

use Orbel\Http\HttpException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Lets a request through only with a valid `Authorization: Bearer <token>`, otherwise `401`.
 * With `SESSION_COOKIE=true`, the session cookie works too, and a request that changes something
 * (not `GET`, `HEAD` or `OPTIONS`) must then send the session's CSRF token in `X-CSRF-Token`, otherwise `403`.
 * The {@see Session} becomes a request attribute, injected into the controller.
 */
final readonly class RequireSession implements MiddlewareInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private Sessions $sessions) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $bearer = self::bearer($request);
        $token = $bearer ?? $this->cookie($request);
        $session = $token === null ? null : $this->sessions->find($token);

        if ($session === null) {
            throw self::unauthorized($token === null);
        }

        if ($bearer === null && !in_array($request->getMethod(), self::SAFE_METHODS, true)
            && !hash_equals($session->csrf(), $request->getHeaderLine('X-CSRF-Token'))) {
            throw new HttpException(403, 'The X-CSRF-Token header is missing or does not match the session.');
        }

        return $handler->handle($request->withAttribute(Session::class, $session));
    }

    /**
     * The `401` of RFC 6750 §3: `Bearer` alone without a token, with `error="invalid_token"` for a wrong one.
     */
    private static function unauthorized(bool $missing): HttpException
    {
        if ($missing) {
            return new HttpException(401, 'A bearer token is required.', headers: ['WWW-Authenticate' => 'Bearer']);
        }

        $detail = 'The token is invalid or expired.';
        $challenge = sprintf('Bearer error="invalid_token", error_description="%s"', $detail);

        return new HttpException(401, $detail, headers: ['WWW-Authenticate' => $challenge]);
    }

    private static function bearer(ServerRequestInterface $request): ?string
    {
        $header = $request->getHeaderLine('Authorization');

        return preg_match('/^Bearer\s+(\S+)$/i', $header, $match) === 1 ? $match[1] : null;
    }

    private function cookie(ServerRequestInterface $request): ?string
    {
        $cookies = $request->getCookieParams();
        $token = $cookies[Sessions::COOKIE] ?? $cookies[Sessions::LEGACY_COOKIE] ?? null;

        return $this->sessions->cookies && is_string($token) && $token !== '' ? $token : null;
    }
}
