<?php

declare(strict_types=1);

namespace Orbel\Http;

/**
 * The answer of a route that creates something: `201`, with its `Location` under the path of the request, such as
 * `/v1/users/3` for `return new Created(UserResponse::of($user));`, or where the handler says:
 *
 * ```php
 * return new Created(PaymentResponse::of($payment), location: '/v1/payments/9');
 * ```
 */
final readonly class Created
{
    /** The last segment of the location; null for a response that has no `id`. */
    public int|string|null $id;

    /**
     * @param Response<covariant object> $response
     * @param int|string|null $id what the path names it by, the `id` of the response by default
     * @param string|null $location its path, when it is not under the one of the request
     */
    public function __construct(
        public Response $response,
        int|string|null $id = null,
        public ?string $location = null,
    ) {
        $own = get_object_vars($response)['id'] ?? null;
        $this->id = $id ?? (is_int($own) || is_string($own) ? $own : null);
    }

    /**
     * Names the version of what was created, as {@see Response::etag()} does.
     */
    public function etag(int|string $version): self
    {
        $this->response->etag($version);

        return $this;
    }
}
