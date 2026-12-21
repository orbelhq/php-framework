<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use ArrayObject;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Records the path of every request it sees, so a test knows which requests a middleware ran for.
 */
final readonly class RecordPaths implements MiddlewareInterface
{
    /**
     * @param ArrayObject<int, string> $paths
     */
    public function __construct(private ArrayObject $paths) {}

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->paths->append($request->getUri()->getPath());

        return $handler->handle($request);
    }
}
