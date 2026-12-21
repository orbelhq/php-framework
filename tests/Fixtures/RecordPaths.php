<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Records the path of every request it sees, so a test knows which requests a middleware ran for.
 */
final class RecordPaths implements MiddlewareInterface
{
    /** @var list<string> */
    public private(set) array $paths = [];

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->paths[] = $request->getUri()->getPath();

        return $handler->handle($request);
    }
}
