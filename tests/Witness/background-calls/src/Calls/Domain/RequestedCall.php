<?php

declare(strict_types=1);

namespace Errands\Calls\Domain;

final readonly class RequestedCall
{
    public function __construct(
        public string $method,
        public string $url,
        public string $nextUrl,
        public string $idempotencyKey,
        public bool $keepsEachAnswer,
    ) {}
}
