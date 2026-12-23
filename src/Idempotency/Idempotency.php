<?php

declare(strict_types=1);

namespace Orbel\Idempotency;

use Orbel\Http\HttpException;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Runs a request once, however many times its client sends it: the first answer is kept in the transaction of its
 * writes, and given again, with `Idempotent-Replayed: true`, to each request with the same `Idempotency-Key`
 * (draft-ietf-httpapi-idempotency-key-header).
 *
 * An exception and a `5xx` are not kept: the transaction is rolled back, so nothing was written, and the key can serve
 * again.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Idempotency implements MiddlewareInterface
{
    public function __construct(private Keys $keys) {}

    /**
     * @throws HttpException 400 without a key, 409 while the first request runs, 422 when the key had another request
     */
    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $attempt = Attempt::of($request);

        return $this->keys->claim($attempt)?->response()->withHeader('Idempotent-Replayed', 'true')
            ?? $this->keys->keep($attempt, static fn(): ResponseInterface => $handler->handle($request));
    }
}
