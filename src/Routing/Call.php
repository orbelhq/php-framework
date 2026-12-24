<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use InvalidArgumentException;
use Orbel\Data\PageRequest;
use Orbel\Http\HttpException;
use Orbel\Http\QueryString;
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
     * @throws HttpException 400 when there is no such page, or for a list of them, `page[]=1`
     */
    public function page(): PageRequest
    {
        $query = new QueryString($this->request->getUri()->getQuery());
        $sent = static fn(string $name): ?string => $query->hasBrackets($name) ? '' : $query->last($name);

        try {
            return PageRequest::of(['page' => $sent('page'), 'per_page' => $sent('per_page')]);
        } catch (InvalidArgumentException $error) {
            throw new HttpException(400, $error->getMessage());
        }
    }
}
