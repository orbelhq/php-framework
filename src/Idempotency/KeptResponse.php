<?php

declare(strict_types=1);

namespace Orbel\Idempotency;

use Nyholm\Psr7\Response;
use Orbel\Codec\Json;
use Psr\Http\Message\ResponseInterface;

/**
 * The answer of a request, as a text that a column holds.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class KeptResponse
{
    private function __construct(public string $text) {}

    /**
     * The body is in base64: it may be no text.
     */
    public static function of(ResponseInterface $response): self
    {
        return new self(Json::encode([
            'status' => $response->getStatusCode(),
            'headers' => $response->getHeaders(),
            'body' => base64_encode((string) $response->getBody()),
        ]));
    }

    public static function stored(string $text): self
    {
        return new self($text);
    }

    public function response(): ResponseInterface
    {
        /** @var array{status: int, headers: array<string, list<string>>, body: string} $kept */
        $kept = Json::decode($this->text);

        return new Response($kept['status'], $kept['headers'], (string) base64_decode($kept['body'], true));
    }
}
