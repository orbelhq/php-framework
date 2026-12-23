<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Response;
use Orbel\Filesystem\Files;
use Orbel\Http\Json;
use Orbel\Routing\OpenApi;
use Psr\Http\Message\ResponseInterface;

/**
 * The OpenAPI document of the routes, `/openapi.json`, and a page to read and try them, `/docs`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ApiDocs
{
    public function __construct(private Application $app) {}

    /**
     * @return array<string, mixed>
     */
    public function document(): array
    {
        $info = [
            'title' => $this->app->env->get('APP_NAME', 'Orbel API'),
            'version' => $this->app->env->get('APP_VERSION', '1.0.0'),
        ];

        return new OpenApi($this->app->router)->document($info);
    }

    /**
     * Answers `/docs` and `/openapi.json`, or gives null for any other path, and out of debug.
     */
    public function answer(string $path): ?ResponseInterface
    {
        $response = match ($this->app->isDebug ? $path : '') {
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
