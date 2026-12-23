<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use InvalidArgumentException;
use Orbel\Domain\PageRequest;
use Orbel\Http\HttpException;
use Orbel\Validation\Params;
use Psr\Http\Message\ServerRequestInterface;

/**
 * A request that reached its route, with the parameters of its path.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Call
{
    /**
     * @param array<string, int|string> $parameters
     * @param Closure(): Params $params reads the input of the route
     */
    public function __construct(
        public ServerRequestInterface $request,
        public array $parameters,
        public Closure $params,
    ) {}

    /**
     * The page of a list that the query asks for.
     *
     * @throws HttpException 400 when there is no such page
     */
    public function page(): PageRequest
    {
        try {
            return PageRequest::of($this->request->getQueryParams());
        } catch (InvalidArgumentException $error) {
            throw new HttpException(400, $error->getMessage());
        }
    }
}
