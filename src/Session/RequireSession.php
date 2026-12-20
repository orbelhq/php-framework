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
        $session = $this->find($request);

        if ($session === null) {
            throw self::unauthorized(self::bearer($request) === null && $this->cookie($request) === null);
        }

        if (self::bearer($request) === null && !in_array($request->getMethod(), self::SAFE_METHODS, true)
            && !hash_equals($session->csrf(), $request->getHeaderLine('X-CSRF-Token'))) {
            throw new HttpException(403, 'The X-CSRF-Token header is missing or does not match the session.');
        }

        return $handler->handle($request->withAttribute(Session::class, $session));
    }

    /**
     * The valid session of the request, from its bearer token or, with `SESSION_COOKIE=true`, its cookie.
     */
    public function find(ServerRequestInterface $request): ?Session
    {
        $token = self::bearer($request) ?? $this->cookie($request);

        return $token === null ? null : $this->sessions->find($token);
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
