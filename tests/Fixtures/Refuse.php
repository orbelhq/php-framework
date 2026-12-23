<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\HttpException;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Refuses every request with one status, like a guard that the client does not pass.
 */
final readonly class Refuse implements MiddlewareInterface
{
    public function __construct(private int $status, private string $detail = 'Refused.') {}

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        throw new HttpException($this->status, $this->detail)->withHeaders(['WWW-Authenticate' => 'Bearer']);
    }
}
