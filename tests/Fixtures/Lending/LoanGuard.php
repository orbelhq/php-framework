<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Lending;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A middleware that uses the port too.
 */
final readonly class LoanGuard implements MiddlewareInterface
{
    public function __construct(private Loans $loans) {}

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request->withAttribute('borrower', $this->loans->borrower(1)));
    }
}
