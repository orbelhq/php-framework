<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Http\Json;
use Psr\Http\Message\ResponseInterface;

/**
 * A response read in tests: status, headers and decoded JSON.
 */
final readonly class TestResponse
{
    public function __construct(public ResponseInterface $response) {}

    public function status(): int
    {
        return $this->response->getStatusCode();
    }

    public function header(string $name): string
    {
        return $this->response->getHeaderLine($name);
    }

    /**
     * @return array<mixed>
     */
    public function json(): array
    {
        $body = (string) $this->response->getBody();

        return $body === '' ? [] : Json::decode($body);
    }
}
