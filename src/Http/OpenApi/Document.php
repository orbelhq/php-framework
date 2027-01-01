<?php

declare(strict_types=1);

namespace Orbel\Http\OpenApi;

use Orbel\Application\ActionMethod;
use Orbel\Routing\Route;
use Orbel\Validation\Schema\NamedSchemas;

/**
 * Writes the documentation of a project from its routes, with OpenAPI 3.1 (H11).
 *
 * @internal
 */
final readonly class Document
{
    private const string VERSION = '3.1.0';

    private const string SCHEMAS = '#/components/schemas/';

    private NamedSchemas $named;

    private Answers $answers;

    private SecuritySchemes $security;

    private DocumentNames $names;

    private function __construct(private Service $service)
    {
        $this->named = new NamedSchemas(DocumentNames::ofClass(...), self::SCHEMAS);
        $this->answers = new Answers($service, new ViewSchemas($this->named));
        $this->security = new SecuritySchemes();
        $this->names = new DocumentNames();
    }

    /** @param list<Route> $routes */
    public static function of(array $routes, Service $service): string
    {
        return new self($service)->write($routes);
    }

    /** @param list<Route> $routes */
    private function write(array $routes): string
    {
        $paths = $this->paths($routes);
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

        return json_encode([
            'openapi' => self::VERSION,
            'info' => ['title' => $this->service->name, 'version' => $this->service->version],
            'paths' => (object) $paths,
            'components' => [
                'schemas' => $this->named->all() + ['Problem' => ProblemSchema::written()],
                'securitySchemes' => (object) $this->security->used(),
            ],
        ], $flags);
    }

    /**
     * `/v1/orders/{id}` and `/v1/orders/{orderId}` are one address for the standard: the first one gives its names.
     *
     * @param list<Route> $routes
     * @return array<string, array<string, mixed>> by address, then by method
     */
    private function paths(array $routes): array
    {
        $written = [];
        $paths = [];

        foreach ($routes as $route) {
            $call = $route->call();

            // A webhook that the project receives is for one service, that already knows it.
            if ($call === null) {
                continue;
            }

            $shape = (string) preg_replace('/\{\w+\}/', '{}', $route->path);
            $path = $written[$shape] ??= $route->path;
            $paths[$path][strtolower($route->method)] = $this->operation($route, $call, $path);
        }

        return $paths;
    }

    /** @return array<string, mixed> */
    private function operation(Route $route, ActionMethod $call, string $path): array
    {
        $sent = new SentFields($route, $call, $this->service, $this->named, $path);

        $optional = [
            'operationId' => $this->names->ofOperation($route),
            'tags' => [DocumentNames::ofGroup($route)],
            'deprecated' => $route->deprecation === null ? null : true,
            'x-feature' => $route->feature?->name,
            'parameters' => $sent->parameters(),
            'requestBody' => $sent->body(),
        ];
        $needed = [
            'security' => $this->security->of($route),
            'responses' => $this->answers->of($route, $call),
        ];

        return array_filter($optional, static fn(mixed $part): bool => $part !== null && $part !== []) + $needed;
    }
}
