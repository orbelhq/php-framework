<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Response;
use Orbel\Config\Config;
use Orbel\Container\ContainerException;
use Orbel\Filesystem\Files;
use Orbel\Http\Json;
use Orbel\Routing\OpenApi;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The OpenAPI document of the routes on `GET /openapi.json`, and a page to read and try them on `GET /docs`.
 * Both are served in development only (`APP_DEBUG=true`).
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ApiDocs
{
    private const array NO_STORE = ['Cache-Control' => 'no-store'];

    public function __construct(private Application $app) {}

    /**
     * @return array<string, mixed>
     */
    public function document(): array
    {
        try {
            $config = $this->app->container->make(Config::class);
        } catch (ContainerException) {
            $config = new Config([]); // an application built without Application::create()
        }

        $name = $config->string('app.name', 'Orbel API');
        $openApi = new OpenApi($this->app->versions);

        return $openApi->document($this->app->router->routes, $name, $config->string('app.version', '1.0.0'));
    }

    /**
     * Answers `/docs` and `/openapi.json`, or returns null for any other request.
     */
    public function handle(ServerRequestInterface $request): ?ResponseInterface
    {
        return in_array($request->getMethod(), ['GET', 'HEAD'], true)
            ? $this->answer($request->getUri()->getPath())
            : null;
    }

    private function answer(string $path): ?ResponseInterface
    {
        return match ($path) {
            '/openapi.json' => new Response(200, self::NO_STORE + ['Content-Type' => 'application/json'], Json::encode(
                $this->document(),
            )),
            '/docs' => $this->page(),
            default => null,
        };
    }

    private function page(): ResponseInterface
    {
        $nonce = bin2hex(random_bytes(16));
        $html = str_replace('{{nonce}}', $nonce, Files::contents(__DIR__ . '/docs.html'));
        $source = sprintf("'nonce-%s'", $nonce);
        $policy = sprintf(
            "default-src 'none'; script-src %s; style-src %1\$s; connect-src 'self'; frame-ancestors 'none'",
            $source,
        );

        return new Response(200, self::NO_STORE + [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => $policy,
        ], $html);
    }
}
