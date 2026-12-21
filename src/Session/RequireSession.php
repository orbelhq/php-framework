<?php

declare(strict_types=1);

namespace Orbel\Session;

use Orbel\Http\HttpException;
use Override;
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
    private const array SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * @param bool $cookies whether the session cookie works too (`SESSION_COOKIE`), not only the bearer token
     */
    public function __construct(private Sessions $sessions, public bool $cookies = false) {}

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $session = $this->find($request) ?? throw $this->unauthorized($request);
        self::checkCsrf($request, $session);

        return $handler->handle($request->withAttribute(Session::class, $session));
    }

    private function unauthorized(ServerRequestInterface $request): HttpException
    {
        return $this->token($request) === null ? self::missingToken() : self::invalidToken();
    }

    /**
     * @throws HttpException 403 when a request of the session cookie changes something without its CSRF token
     */
    private static function checkCsrf(ServerRequestInterface $request, Session $session): void
    {
        if (self::needsCsrf($request) && !hash_equals($session->csrf(), $request->getHeaderLine('X-CSRF-Token'))) {
            throw new HttpException(403, 'The X-CSRF-Token header is missing or does not match the session.');
        }
    }

    /**
     * A request that changes something with the cookie: a bearer token is never sent by the browser on its own.
     */
    private static function needsCsrf(ServerRequestInterface $request): bool
    {
        return self::bearer($request) === null && !in_array($request->getMethod(), self::SAFE_METHODS, true);
    }

    /**
     * The valid session of the request, from its bearer token or, with `SESSION_COOKIE=true`, its cookie.
     */
    public function find(ServerRequestInterface $request): ?Session
    {
        $token = $this->token($request);

        return $token === null ? null : $this->sessions->find($token);
    }

    /**
     * The token of the request: its bearer token or, with `SESSION_COOKIE=true`, its cookie.
     */
    private function token(ServerRequestInterface $request): ?string
    {
        return self::bearer($request) ?? $this->cookie($request);
    }

    /**
     * The `401` of RFC 6750 §3 without a token: the challenge is `Bearer` alone.
     */
    private static function missingToken(): HttpException
    {
        return new HttpException(401, 'A bearer token is required.')->headers(['WWW-Authenticate' => 'Bearer']);
    }

    /**
     * The `401` of RFC 6750 §3 for a wrong or expired token: `error="invalid_token"`.
     */
    private static function invalidToken(): HttpException
    {
        $detail = 'The token is invalid or expired.';
        $challenge = sprintf('Bearer error="invalid_token", error_description="%s"', $detail);

        return new HttpException(401, $detail)->headers(['WWW-Authenticate' => $challenge]);
    }

    private static function bearer(ServerRequestInterface $request): ?string
    {
        $header = $request->getHeaderLine('Authorization');

        return preg_match('/^Bearer\s+(\S+)\z/i', $header, $match) === 1 ? $match[1] : null;
    }

    private function cookie(ServerRequestInterface $request): ?string
    {
        return $this->cookies ? self::filled($request->getCookieParams()[Sessions::COOKIE] ?? null) : null;
    }

    private static function filled(mixed $token): ?string
    {
        return is_string($token) && $token !== '' ? $token : null;
    }
}
