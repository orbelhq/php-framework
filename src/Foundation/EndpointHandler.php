<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Domain\Page;
use Orbel\Http\Created;
use Orbel\Http\Json;
use Orbel\Routing\Call;
use Orbel\Routing\Endpoint;
use Orbel\Validation\Params;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Runs the handler of a route with the values of the request, and answers with what it returns: `200`, `201` with its
 * `Location` for a {@see Created}, `204` for nothing, or a PSR-7 response as it is.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class EndpointHandler implements RequestHandlerInterface
{
    /**
     * @param list<string> $parts the parts of the path of the request
     */
    public function __construct(private Endpoint $endpoint, private array $parts) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $params = fn(): Params => new InputReader($this->endpoint)->read($request);
        $answer = $this->endpoint->action->run(new Call($request, $this->endpoint->parameters($this->parts), $params));

        return match (true) {
            $answer === null => Json::noContent(),
            $answer instanceof ResponseInterface => $answer,
            $answer instanceof Created => self::created($request, $answer),
            default => Json::ok($this->shown($answer)),
        };
    }

    /**
     * The answer, once each row of a page is what the route says: a stored model never leaves by mistake.
     *
     * @throws LogicException when a row is something else
     */
    private function shown(mixed $answer): mixed
    {
        $class = (string) $this->endpoint->route->returns;
        $isShown = static fn(mixed $row): bool => is_object($row) && is_a($row, $class);

        if ($answer instanceof Page && !array_all($answer->rows, $isShown)) {
            throw new LogicException(sprintf('Each row of the page must be a %s.', $class));
        }

        return $answer;
    }

    private static function created(ServerRequestInterface $request, Created $created): ResponseInterface
    {
        $response = Json::ok($created->response)->withStatus(201);
        $location = sprintf('%s/%s', rtrim($request->getUri()->getPath(), '/'), rawurlencode((string) $created->id));

        return $created->id === null ? $response : $response->withHeader('Location', $location);
    }
}
