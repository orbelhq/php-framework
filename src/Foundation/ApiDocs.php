<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Response;
use Orbel\Codec\Json;
use Orbel\Filesystem\Files;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Router;
use Psr\Http\Message\ResponseInterface;

/**
 * The OpenAPI document of the routes, `/openapi.json`, and a page to read and try them, `/docs`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ApiDocs
{
    /**
     * @param array{name: string, version: string} $identity how the document names the API
     */
    public function __construct(private Router $router, private array $identity) {}

    /**
     * @return array<string, mixed>
     */
    public function document(): array
    {
        ['name' => $title, 'version' => $version] = $this->identity;

        return new OpenApi($this->router)->document(['title' => $title, 'version' => $version]);
    }

    /**
     * Answers `/docs` and `/openapi.json`, or gives null for any other path.
     */
    public function answer(string $path): ?ResponseInterface
    {
        $response = match ($path) {
            '/openapi.json' => new Response(
                200,
                ['Content-Type' => 'application/json'],
                Json::encode($this->document()),
            ),
            '/docs' => self::page(),
            default => null,
        };

        return $response?->withHeader('Cache-Control', 'no-store');
    }

    private static function page(): ResponseInterface
    {
        $nonce = bin2hex(random_bytes(16));
        $html = str_replace('{{nonce}}', $nonce, Files::contents(__DIR__ . '/docs.html'));
        $policy = sprintf(
            "default-src 'none'; script-src 'nonce-%1\$s'; style-src 'nonce-%1\$s'; connect-src 'self'; "
            . "frame-ancestors 'none'",
            $nonce,
        );

        return new Response(200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => $policy,
        ], $html);
    }
}
