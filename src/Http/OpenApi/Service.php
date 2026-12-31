<?php

declare(strict_types=1);

namespace Orbel\Http\OpenApi;

/**
 * What every address of the document depends on.
 *
 * @internal
 */
final readonly class Service
{
    /** @param bool $acceptsIdempotencyKeys whether the project uses `Idempotency-Key` (H10) */
    public function __construct(
        public string $name,
        public string $version,
        public int $requestsPerMinute,
        public int $signInsPerIp,
        public bool $acceptsIdempotencyKeys,
    ) {}
}
