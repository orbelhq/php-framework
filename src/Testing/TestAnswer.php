<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Http\Message\OutgoingResponse;

/** What the API answered to a test. */
final readonly class TestAnswer
{
    /**
     * @internal
     * @param string $code the code of the refusal, such as `order_already_shipped`, or an empty text
     * @param array<mixed> $body
     */
    public function __construct(public int $status, public string $code, public array $body) {}

    /** @internal */
    public static function of(OutgoingResponse $response): self
    {
        $isJson = $response->content !== '' && json_validate($response->content);

        return new self(
            $response->status,
            $response->errorCode,
            $isJson ? (array) json_decode($response->content, true, flags: JSON_THROW_ON_ERROR) : [],
        );
    }
}
