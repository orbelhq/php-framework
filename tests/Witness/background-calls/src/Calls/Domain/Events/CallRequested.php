<?php

declare(strict_types=1);

namespace Errands\Calls\Domain\Events;

use Errands\Calls\Domain\CallId;

final readonly class CallRequested
{
    public function __construct(
        public CallId $callId,
        public string $method,
        public string $url,
        public string $nextUrl,
        public string $idempotencyKey,
        public bool $keepsEachAnswer,
    ) {}
}
