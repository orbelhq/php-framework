<?php

declare(strict_types=1);

namespace Errands\Calls\Application;

use Orbel\Validation\OneOf;

final class RequestCallInput
{
    #[OneOf('GET', 'POST', 'PATCH')]
    public string $method;

    public string $url;

    public string $nextUrl = '';

    public string $idempotencyKey = '';

    public bool $isLong = false;

    public bool $keepsEachAnswer = false;
}
