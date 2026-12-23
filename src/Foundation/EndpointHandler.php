<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Data\Page;
use Orbel\Http\Accepted;
use Orbel\Http\Created;
use Orbel\Http\HttpException;
use Orbel\Http\JsonResponse;
use Orbel\Http\Response;
use Orbel\Routing\Call;
use Orbel\Routing\Endpoint;
use Orbel\Routing\Router;
use Orbel\Validation\Params;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Runs the handler of a route with the values of the request, and answers with what it returns: `200`, `201` with its
 * `Location` for a {@see Created}, `202` for an {@see Accepted}, `204` for nothing, or a PSR-7 response as it is.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class EndpointHandler implements RequestHandlerInterface
{
    /**
     * @param list<string> $parts the parts of the path of the request
     */
    public function __construct(private Endpoint $endpoint, private array $parts, private Validators $validators) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->checkCondition($request);
        $params = fn(): Params => new InputReader($this->endpoint)->read($request);
        $answer = $this->endpoint->action->run(new Call($request, $this->endpoint->parameters($this->parts), $params));

        $response = $this->response($request, $this->shown($answer));

        return match (true) {
            $answer instanceof Response => $this->validators->given($request, $response, $answer),
            $answer instanceof Created => $this->validators->given($request, $response, $answer->response),
            default => $response,
        };
    }

    /**
     * Refuses the condition of a write whose handler does not check it: the client would believe that it was.
     * `If-None-Match: *` asks not to write over a resource.
     *
     * @throws HttpException 412, or 428 when the route requires a condition that the request does not send
     */
    private function checkCondition(ServerRequestInterface $request): void
    {
        $sent = array_find(['If-Match', 'If-None-Match'], $request->hasHeader(...));

        if ($sent !== null && $this->endpoint->action->ignoresCondition) {
            throw new HttpException(412, sprintf('This route does not check %s: send the request without it.', $sent));
        }

        if ($sent !== 'If-Match' && $this->endpoint->route->needsPrecondition) {
            throw new HttpException(428, 'Send If-Match with the ETag that a GET of the resource gives.');
        }
    }

    private function response(ServerRequestInterface $request, mixed $answer): ResponseInterface
    {
        return match (true) {
            $answer === null => JsonResponse::noContent(),
            $answer instanceof ResponseInterface => $answer,
            $answer instanceof Page => JsonResponse::ok($answer->rows, $answer->meta()),
            default => $this->written($request, $answer),
        };
    }

    private function written(ServerRequestInterface $request, mixed $answer): ResponseInterface
    {
        return match (true) {
            $answer instanceof Created => $this->created($request, $answer),
            $answer instanceof Accepted => self::accepted($answer),
            default => JsonResponse::ok($answer),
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

    private static function accepted(Accepted $accepted): ResponseInterface
    {
        $headers = ['Location' => $accepted->location, 'Retry-After' => $accepted->retryAfter];
        $response = JsonResponse::ok($accepted->response)->withStatus(202);

        foreach (array_filter($headers, static fn(mixed $value): bool => $value !== null) as $name => $value) {
            $response = $response->withHeader($name, (string) $value);
        }

        return $response;
    }

    private function created(ServerRequestInterface $request, Created $created): ResponseInterface
    {
        $response = JsonResponse::ok($created->response)->withStatus(201);
        $location = $created->location ?? $this->under($request->getUri()->getPath(), $created->id);

        return $location === null ? $response : $response->withHeader('Location', $location);
    }

    /**
     * The path of what was created, with the version that a client named in `Accept-Version`: the path leads there
     * without the header.
     */
    private function under(string $path, int|string|null $id): ?string
    {
        $isShort = $this->endpoint->version !== null && !Router::isVersioned($path);
        $version = $isShort ? '/v' . $this->endpoint->version : '';

        return $id === null ? null : sprintf('%s%s/%s', $version, rtrim($path, '/'), rawurlencode((string) $id));
    }
}
