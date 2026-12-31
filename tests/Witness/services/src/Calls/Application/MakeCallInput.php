<?php

declare(strict_types=1);

namespace Relay\Calls\Application;

use Orbel\Domain\ListOf;

final class MakeCallInput
{
    public HttpMethod $method;

    public string $url;

    /** @var list<HeaderInput> */
    #[ListOf(HeaderInput::class)]
    public array $headers = [];

    public BodyKind $body = BodyKind::None;

    public bool $hasFallback = false;
}
