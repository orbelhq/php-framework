<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

/**
 * What the headers of a request ask of its transaction.
 *
 * @internal
 */
final readonly class Preconditions
{
    /** @param ?int $version the one that the caller read, from If-Match */
    public function __construct(
        public ?int $version = null,
        public ?IdempotencyKey $key = null,
        public string $requestHash = '',
    ) {}
}
