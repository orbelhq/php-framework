<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Orbel\Routing\RouteMatch;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The last handler of the pipeline: reads the input, calls the controller and builds the JSON response: `201` for
 * what a `POST` returns, `200` for any other method, `204` when the controller returns nothing.
 */
final readonly class RouteHandler implements RequestHandlerInterface
{
    private const BODY_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(private ControllerInvoker $invoker) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $match = $request->getAttribute(RouteMatch::class);

        if (!$match instanceof RouteMatch) {
            throw new LogicException('The request has no matched route.');
        }

        $result = $this->invoker->invoke($match, $request, $this->input($request));

        return match (true) {
            $result instanceof ResponseInterface => $result,
            $result === null => Json::noContent(),
            $request->getMethod() === 'POST' => Json::created($result),
            default => Json::ok($result),
        };
    }

    /**
     * @return array<mixed>
     */
    private function input(ServerRequestInterface $request): array
    {
        if (!in_array($request->getMethod(), self::BODY_METHODS, true)) {
            return $request->getQueryParams();
        }

        $body = (string) $request->getBody();

        if (trim($body) === '') {
            return [];
        }

        if (!str_contains($request->getHeaderLine('Content-Type'), 'json')) {
            throw new HttpException(415, 'Send the request body as application/json.');
        }

        return Json::decode($body);
    }
}
