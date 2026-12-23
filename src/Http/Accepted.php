<?php

declare(strict_types=1);

namespace Orbel\Http;

/**
 * The answer of a route that started a work which ends later: `202`, with where the client reads how it goes, and the
 * seconds to wait before it asks:
 *
 * ```php
 * return new Accepted(ExportResponse::of($export), '/v1/exports/9', 5);
 * ```
 */
final readonly class Accepted
{
    /**
     * @param Response<covariant object> $response
     * @param string|null $location the path that tells how the work goes, in `Location`
     * @param int|null $retryAfter in `Retry-After`
     */
    public function __construct(
        public Response $response,
        public ?string $location = null,
        public ?int $retryAfter = null,
    ) {}
}
