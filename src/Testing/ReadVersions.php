<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Http\Message\OutgoingResponse;

/**
 * The last version that each address gave, as a client keeps it.
 *
 * @internal
 */
final class ReadVersions
{
    /** @var array<string, string> */
    private array $byAddress = [];

    public function of(string $address): string
    {
        return $this->byAddress[$address] ?? '';
    }

    public function keep(string $address, OutgoingResponse $response): void
    {
        if (isset($response->headers['ETag'])) {
            // What is created has its own address.
            $this->byAddress[$response->headers['Location'] ?? $address] = $response->headers['ETag'];
        }
    }
}
