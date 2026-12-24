<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Stream;
use Orbel\Codec\Json;
use Orbel\Http\QueryString;
use Orbel\Mcp\Server;
use Orbel\Routing\Endpoint;
use Orbel\Routing\Segment;
use Orbel\Validation\Field;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Turns the call of a tool into a request to its route, with the headers of the message, such as `Authorization`: its
 * guards and its checks run as for any other request.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ToolCalls
{
    /** The headers that speak of the message, not of the call. */
    private const array DROPPED = ['If-Match', 'If-None-Match', 'Accept-Version', 'Content-Length'];

    public function __construct(private ServerRequestInterface $message, private RequestHandlerInterface $routes) {}

    /**
     * The result of the tool: the body as a text, an error from `400` on, and its JSON as structured content.
     *
     * @param array<array-key, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    public function call(Endpoint $endpoint, array $arguments): array
    {
        $parameters = array_filter(
            $endpoint->action->segments,
            static fn(Segment $segment): bool => $segment->isParameter(),
        );
        $wrong = array_find(
            $parameters,
            static fn(Segment $segment): bool => !$segment->takes(self::text($arguments[$segment->text] ?? null)),
        );

        return $wrong === null
            ? self::result($this->routes->handle($this->request($endpoint, $arguments)))
            : Server::text(sprintf('The argument "%s" is missing or wrong.', $wrong->text), true);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? (string) $value : '';
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    private function request(Endpoint $endpoint, array $arguments): ServerRequestInterface
    {
        $parts = array_map(
            static fn(Segment $segment): string => $segment->isParameter()
                ? rawurlencode(self::text($arguments[$segment->text]))
                : $segment->text,
            $endpoint->action->segments,
        );
        $fields = array_diff_key($arguments, array_flip(array_column($endpoint->action->segments, 'text')));
        $isQuery = $endpoint->action->readsQuery();
        $query = $isQuery ? QueryString::write(self::texts($endpoint, $fields)) : '';
        $uri = $this->message->getUri()->withPath('/' . implode('/', $parts))->withQuery($query);
        parse_str($query, $values);

        return $this->bare()->withMethod($endpoint->route->method)->withUri($uri, true)->withQueryParams($values)
            ->withBody(Stream::create($isQuery || $fields === [] ? '' : Json::encode((object) $fields)));
    }

    private function bare(): ServerRequestInterface
    {
        return array_reduce(
            self::DROPPED,
            static fn(ServerRequestInterface $request, string $name): ServerRequestInterface
                => $request->withoutHeader($name),
            $this->message,
        );
    }

    /**
     * The arguments as a query writes them: each element of a list, and nothing for null.
     *
     * @param array<array-key, mixed> $arguments
     *
     * @return array<array-key, list<string>>
     */
    private static function texts(Endpoint $endpoint, array $arguments): array
    {
        $fields = $endpoint->action->params->fields ?? [];
        $names = array_column(array_filter($fields, static fn(Field $field): bool => $field->isList()), 'name');
        $texts = [];

        foreach ($arguments as $name => $value) {
            $values = is_array($value) && in_array($name, $names, true) ? $value : [$value];
            $sent = array_filter($values, static fn(mixed $one): bool => $one !== null);
            $texts[$name] = array_map(self::written(...), array_values($sent));
        }

        return $texts;
    }

    /**
     * A value as a query writes it: `true` for true, `7` for 7.
     */
    private static function written(mixed $value): string
    {
        return is_string($value) ? $value : Json::encode($value);
    }

    /**
     * @return array<string, mixed>
     */
    private static function result(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        $structured = json_decode($body, true);

        return Server::text($body, $response->getStatusCode() >= 400)
            + (is_array($structured) ? ['structuredContent' => $structured] : []);
    }
}
