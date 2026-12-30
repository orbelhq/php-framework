<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use JsonException;

/** What another service answered. */
final readonly class HttpResponse
{
    /**
     * @internal
     * @param array<string, string> $headers by name, in lower case
     */
    public function __construct(public int $status, public string $body = '', private array $headers = []) {}

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    /**
     * @return array<mixed>
     * @throws ServiceFailed when the service did not answer an object or a list
     */
    public function json(): array
    {
        try {
            $read = json_decode($this->body, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $read = null;
        }

        return is_array($read) ? $read : throw new ServiceFailed('The answer of the service is not JSON.', $this);
    }

    /** @return array{status: int} never what a service says about a person (B46) */
    public function __debugInfo(): array
    {
        return ['status' => $this->status];
    }
}
