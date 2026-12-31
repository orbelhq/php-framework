<?php

declare(strict_types=1);

namespace Errands\Services\Infrastructure;

use Errands\Services\Application\SendCallInput;
use Errands\Services\Application\ServiceGateway;
use LogicException;
use Orbel\Http\Client\Http;
use Override;

final readonly class HttpServiceGateway implements ServiceGateway
{
    #[Override]
    public function call(string $url, SendCallInput $call): int
    {
        $key = $call->idempotencyKey;
        $request = Http::withHeaders($key === '' ? [] : ['Idempotency-Key' => $key]);

        $answer = match ($call->method) {
            'GET' => $request->get($url),
            'POST' => $request->post($url),
            'PATCH' => $request->patch($url),
            default => throw new LogicException("{$call->method} is not a method of this project."),
        };

        return strlen($answer->body);
    }

    #[Override]
    public function callWithMoreTime(string $url): int
    {
        return strlen(Http::withTimeout('30 seconds')->withMaxMegabytes(3)->post($url)->body);
    }
}
