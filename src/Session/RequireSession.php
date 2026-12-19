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
 * The {@see Session} becomes a request attribute, injected into the controller.
 */
final readonly class RequireSession implements MiddlewareInterface
{
    public function __construct(private Sessions $sessions) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $header = $request->getHeaderLine('Authorization');
        $token = preg_match('/^Bearer\s+(\S+)$/i', $header, $match) === 1 ? $match[1] : '';
        $session = $this->sessions->find($token);

        if ($session === null) {
            $detail = $token === '' ? 'A bearer token is required.' : 'The token is invalid or expired.';

            throw new HttpException(401, $detail, headers: ['WWW-Authenticate' => 'Bearer']);
        }

        return $handler->handle($request->withAttribute(Session::class, $session));
    }
}
