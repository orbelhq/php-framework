<?php

declare(strict_types=1);

namespace Errands\Services\Application;

use Errands\Services\Domain\CallId;

final class SendCallInput
{
    public CallId $callId;

    public string $method;

    public string $url;

    public string $nextUrl;

    public string $idempotencyKey;

    public bool $keepsEachAnswer;
}
