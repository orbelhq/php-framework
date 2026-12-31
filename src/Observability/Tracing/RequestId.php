<?php

declare(strict_types=1);

namespace Orbel\Observability\Tracing;

/** @internal */
final readonly class RequestId
{
    private function __construct(public string $value) {}

    public static function from(string $received): self
    {
        $isSafe = preg_match('/\A[A-Za-z0-9._-]{1,64}\z/', $received) === 1;

        return new self($isSafe ? $received : bin2hex(random_bytes(16)));
    }
}
